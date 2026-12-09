<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Gateways\PayPal;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Src\Payments\Payments\Domain\Contracts\PaymentGateway;
use Src\Payments\Payments\Domain\Exceptions\GatewayUnavailableException;
use Src\Payments\Payments\Domain\ValueObjects\ChargeReference;
use Src\Payments\Payments\Domain\ValueObjects\ChargeRequest;
use Src\Payments\Payments\Domain\ValueObjects\ChargeResult;
use Src\Payments\Payments\Domain\ValueObjects\PaymentEvent;
use Src\Payments\Payments\Domain\ValueObjects\PaymentId;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Payments\Payments\Domain\ValueObjects\RefundId;
use Src\Payments\Payments\Domain\ValueObjects\RefundRequest;
use Src\Payments\Payments\Domain\ValueObjects\RefundResult;
use Src\Payments\Payments\Infrastructure\Gateways\GatewayMoney;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class PayPalGateway implements PaymentGateway
{
    /** Notices about the capture of an order; the refund of a capture has its own notice and the rest change no payment. */
    private const array CAPTURE_EVENTS = ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED'];

    /**
     * Answers to a refund request that refuse it: an invalid request (400), a capture that may not be refunded (403) or
     * that PayPal does not know (404), and one it cannot process (422). Any other error says nothing about the refund.
     */
    private const array REFUND_REFUSALS = [400, 403, 404, 422];

    /** The notice PayPal sends when a merchant refunds a capture (#97); its resource is the refund. */
    private const string REFUND_EVENT = 'PAYMENT.CAPTURE.REFUNDED';

    /** Orders v2 rejects values above 9,999,999.99 with MAX_VALUE_EXCEEDED. */
    private const int MAX_CHARGE_CENTS = 999_999_999;

    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private string $returnUrl,
        private string $cancelUrl,
        private string $webhookId = '',
        private string $baseUrl = 'https://api-m.sandbox.paypal.com',
        private int $timeout = 10,
        private int $connectTimeout = 3,
    ) {
        if ($clientId === '' || $clientSecret === '' || ! in_array($baseUrl, ['https://api-m.sandbox.paypal.com', 'https://api.sandbox.paypal.com'], true) || $timeout <= 0 || $connectTimeout <= 0) {
            throw new InvalidValueException('payments.invalid_configuration');
        }
    }

    public function supportedMethods(): array
    {
        return [PaymentMethod::Card];
    }

    public function validateCharge(ChargeRequest $request): void
    {
        $this->chargeAmount($request);
    }

    private function chargeAmount(ChargeRequest $request): int
    {
        if ($request->method !== PaymentMethod::Card) {
            throw new InvalidValueException('payments.unsupported_method');
        }

        $cents = GatewayMoney::dollarsFromColones($request->amount, $request->exchangeRate);
        if ($cents > self::MAX_CHARGE_CENTS) {
            throw new InvalidValueException('payments.paypal_amount_above_limit');
        }

        return $cents;
    }

    public function create(ChargeRequest $request): ChargeResult
    {
        $amount = $this->chargeAmount($request);
        $response = $this->send(fn (PendingRequest $http): Response => $this->timedRequest('create_order', fn (): Response => $http->withHeaders(['PayPal-Request-Id' => $this->idempotencyKey($request->paymentId, 'create')])->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $request->paymentId,
                'custom_id' => $request->businessId.':'.$request->paymentId,
                'amount' => ['currency_code' => 'USD', 'value' => GatewayMoney::decimal($amount)],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => ['return_url' => $this->returnUrl, 'cancel_url' => $this->cancelUrl, 'user_action' => 'PAY_NOW']]],
        ])));

        if ($this->declined($response)) {
            return new ChargeResult($request->paymentId, PaymentStatus::Failed, 'USD', $amount);
        }

        $reference = $this->string($response->json('id'));
        $links = $response->json('links');
        $url = null;

        if (is_array($links)) {
            foreach ($links as $link) {
                if (is_array($link) && in_array($link['rel'] ?? null, ['approve', 'payer-action'], true) && is_string($link['href'] ?? null)) {
                    $url = $link['href'];
                    break;
                }
            }
        }

        if ($url === null || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'www.sandbox.paypal.com') {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        return new ChargeResult($reference, PaymentStatus::Pending, 'USD', $amount, $url, $reference);
    }

    public function status(ChargeReference $reference): ChargeResult
    {
        return $this->readStatus($reference);
    }

    public function abandon(ChargeReference $reference): ChargeResult
    {
        return $this->readStatus($reference, abandon: true);
    }

    private function readStatus(ChargeReference $reference, bool $abandon = false): ChargeResult
    {
        if ($reference->currency !== 'USD' || $reference->chargedAmount <= 0) {
            throw new InvalidValueException('payments.invalid_amount');
        }

        $response = $this->send(fn (PendingRequest $http): Response => $http->get('/v2/checkout/orders/'.rawurlencode($reference->providerReference)));

        if ($response->json('id') !== $reference->providerReference) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $this->validatePurchaseUnits($response);
        $this->validateAmount($response->json('purchase_units.0.amount'), $reference->chargedAmount);
        $captures = $response->json('purchase_units.0.payments.captures');

        if (is_array($captures) && $captures !== []) {
            return $this->captureResult($response, $reference, $abandon);
        }

        if ($abandon && $reference->captureReference !== null) {
            // A capture was already seen. A response that omits it cannot confirm the order is uncharged.
            return new ChargeResult($reference->providerReference, PaymentStatus::Pending, 'USD', $reference->chargedAmount, checkoutReference: $reference->providerReference);
        }

        if ($response->json('status') === 'APPROVED') {
            if ($abandon || ! $reference->captureAllowed) {
                return new ChargeResult($reference->providerReference, $abandon ? PaymentStatus::Expired : PaymentStatus::Pending, 'USD', $reference->chargedAmount, checkoutReference: $reference->providerReference);
            }
            $capture = $this->send(fn (PendingRequest $http): Response => $http->withHeaders(['PayPal-Request-Id' => $this->idempotencyKey($reference->paymentId, 'capture')])->withBody('{}', 'application/json')->post('/v2/checkout/orders/'.rawurlencode($reference->providerReference).'/capture'));

            if ($this->declined($capture)) {
                return new ChargeResult($reference->providerReference, PaymentStatus::Failed, 'USD', $reference->chargedAmount, checkoutReference: $reference->providerReference);
            }

            return $this->captureResult($capture, $reference);
        }

        $status = match ($response->json('status')) {
            'CREATED', 'SAVED', 'PAYER_ACTION_REQUIRED' => $abandon ? PaymentStatus::Expired : PaymentStatus::Pending,
            'VOIDED' => PaymentStatus::Expired,
            default => $this->unknownStatus($reference->paymentId),
        };

        return new ChargeResult($reference->providerReference, $status, 'USD', $reference->chargedAmount, checkoutReference: $reference->providerReference);
    }

    /**
     * Each refund converts the running total of the payment's refunds at the exchange rate of the original payment and
     * returns the difference, so the refunds of a payment add up to exactly the cents PayPal captured when they return
     * all of it, however each conversion rounds (R37).
     */
    public function refundAmount(int $amount, int $refundedBefore, ?string $exchangeRate): int
    {
        $before = $refundedBefore > 0 ? GatewayMoney::dollarsFromColones($refundedBefore, $exchangeRate) : 0;
        $total = GatewayMoney::dollarsFromColones($refundedBefore + $amount, $exchangeRate);
        $cents = $total - $before;

        if ($cents <= 0 || $total > 2_147_483_647) {
            throw new InvalidValueException('payments.invalid_amount');
        }

        return $cents;
    }

    /**
     * Refund the capture of the payment with the cents fixed when the refund started, under an idempotency key of the
     * refund, so PayPal never creates the same refund twice. The custom_id carries `businessId:refundId`, which the
     * notice of the refund brings back. A refusal of PayPal (REFUND_REFUSALS, such as an amount above what is left of
     * the capture) leaves the refund failed. With the reference of a refund PayPal already accepted, only its state is
     * asked.
     */
    public function refund(RefundRequest $request): RefundResult
    {
        if ($request->providerRefundReference !== null) {
            $reference = $request->providerRefundReference;
            $refund = $this->send(fn (PendingRequest $http): Response => $http->get('/v2/payments/refunds/'.rawurlencode($reference)));

            return $this->refundResult($refund, $request, $reference);
        }

        $capture = $request->captureReference ?? throw new InvalidValueException('payments.invalid_refund');
        $refund = $this->send(fn (PendingRequest $http): Response => $http->withHeaders([
            'PayPal-Request-Id' => $this->idempotencyKey($request->refundId, 'refund'),
            'Prefer' => 'return=representation',
        ])->post('/v2/payments/captures/'.rawurlencode($capture).'/refund', [
            'amount' => ['currency_code' => 'USD', 'value' => GatewayMoney::decimal($request->chargedAmount)],
            'custom_id' => $request->businessId.':'.$request->refundId,
        ]), answers: self::REFUND_REFUSALS);

        // PayPal refused the request and created no refund: a request it finds invalid, a capture it does not let
        // refund or does not know, or one it cannot process does not change by sending it again, so the refund fails.
        if (in_array($refund->status(), self::REFUND_REFUSALS, true)) {
            return new RefundResult(null, 'failed');
        }

        return $this->refundResult($refund, $request);
    }

    /**
     * PayPal keeps the PayPal-Request-Id of a refund and answers the same refund when the request comes again, so a
     * refund whose answer was lost is asked again by the retries of the queue.
     */
    public function resendsRefunds(): bool
    {
        return true;
    }

    /** Check that PayPal answers about this refund, in dollars and for its exact cents, and read its state. */
    private function refundResult(Response $response, RefundRequest $request, ?string $expectedReference = null): RefundResult
    {
        $reference = $this->string($response->json('id'));

        if ($expectedReference !== null && $reference !== $expectedReference) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $this->validateAmount($response->json('amount'), $request->chargedAmount);

        return new RefundResult($reference, match ($response->json('status')) {
            'COMPLETED' => 'succeeded',
            'FAILED', 'CANCELLED' => 'failed',
            'PENDING' => 'pending',
            default => $this->unknownRefundStatus($request->refundId),
        });
    }

    public function verifyWebhook(string $body, array $headers): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);

        if ($this->webhookId === '') {
            return false;
        }

        foreach (['paypal-auth-algo', 'paypal-cert-url', 'paypal-transmission-id', 'paypal-transmission-sig', 'paypal-transmission-time'] as $required) {
            if (! isset($headers[$required]) || $headers[$required] === '') {
                return false;
            }
        }

        $event = json_decode($body);

        if (! is_object($event)) {
            return false;
        }

        $verification = json_encode([
            'auth_algo' => $headers['paypal-auth-algo'],
            'cert_url' => $headers['paypal-cert-url'],
            'transmission_id' => $headers['paypal-transmission-id'],
            'transmission_sig' => $headers['paypal-transmission-sig'],
            'transmission_time' => $headers['paypal-transmission-time'],
            'webhook_id' => $this->webhookId,
        ], JSON_THROW_ON_ERROR);
        $payload = substr($verification, 0, -1).',"webhook_event":'.$body.'}';
        // PayPal refusing to verify what the notice brings (400 or 422) means its origin is not verified, as a FAILURE
        // does; its 401, a 5xx or a lost connection mean PayPal could not check it, and the notice must come again.
        $response = $this->send(fn (PendingRequest $http): Response => $http->withBody($payload, 'application/json')->post('/v1/notifications/verify-webhook-signature'), answers: [400, 422]);

        return $response->successful() && $response->json('verification_status') === 'SUCCESS';
    }

    /**
     * A PayPal notice has its own `id` and `event_type`. An approved order is not a payment: it names the order, and
     * the authoritative query then captures it. A capture names its order in `supplementary_data`. Both bring back
     * the `custom_id` Archivum sent, `businessId:paymentId`, and an amount in dollars that the payment keeps in cents.
     */
    public function parseWebhook(string $body): PaymentEvent
    {
        $event = json_decode($body, true);
        $id = is_array($event) ? ($event['id'] ?? null) : null;
        $type = is_array($event) ? ($event['event_type'] ?? null) : null;
        $resource = is_array($event) ? ($event['resource'] ?? null) : null;

        if (! is_string($id) || ! is_string($type) || ! is_array($resource)) {
            throw new InvalidValueException('payments.invalid_webhook');
        }

        if ($type === 'CHECKOUT.ORDER.APPROVED') {
            $unit = $resource['purchase_units'][0] ?? null;

            return $this->chargeEvent($id, $type, $resource['id'] ?? null, is_array($unit) ? $unit : []);
        }

        if (in_array($type, self::CAPTURE_EVENTS, true)) {
            return $this->chargeEvent($id, $type, $resource['supplementary_data']['related_ids']['order_id'] ?? null, $resource);
        }

        if ($type === self::REFUND_EVENT) {
            return $this->refundEvent($id, $type, $resource);
        }

        return new PaymentEvent('paypal', $id, $type);
    }

    /**
     * A notice about a refund: its resource is the refund, with its own `id` and amount. It names the capture it returns
     * in its link `up` and brings back the custom_id Archivum sent with it, `businessId:refundId`.
     *
     * @param  array<mixed>  $refund
     */
    private function refundEvent(string $id, string $type, array $refund): PaymentEvent
    {
        if (! is_string($refund['id'] ?? null)) {
            throw new InvalidValueException('payments.invalid_webhook');
        }

        $parts = is_string($refund['custom_id'] ?? null) ? explode(':', $refund['custom_id']) : [];
        [$businessId, $refundId] = $this->ownRefundReferences(count($parts) === 2 ? $parts[0] : null, count($parts) === 2 ? $parts[1] : null);
        $amount = is_array($refund['amount'] ?? null) ? $refund['amount'] : [];
        $currency = $amount['currency_code'] ?? null;

        return new PaymentEvent('paypal', $id, $type, $this->captureOf($refund), $businessId, null, is_string($currency) ? $currency : null,
            GatewayMoney::cents($amount['value'] ?? null), $refund['id'], $refundId);
    }

    /**
     * The capture a refund returns, from its link `up` to /v2/payments/captures/{id}.
     *
     * @param  array<mixed>  $refund
     */
    private function captureOf(array $refund): ?string
    {
        $links = is_array($refund['links'] ?? null) ? $refund['links'] : [];

        foreach ($links as $link) {
            if (is_array($link) && ($link['rel'] ?? null) === 'up' && is_string($link['href'] ?? null)
                && preg_match('#/v2/payments/captures/([^/?\#]+)$#', $link['href'], $matches) === 1) {
                return rawurldecode($matches[1]);
            }
        }

        return null;
    }

    /**
     * The identifiers Archivum sent in the custom_id of a refund; both must be valid or neither is used.
     *
     * @return array{?BusinessId, ?RefundId}
     */
    private function ownRefundReferences(?string $businessId, ?string $refundId): array
    {
        try {
            return [new BusinessId($businessId ?? ''), new RefundId($refundId ?? '')];
        } catch (InvalidValueException) {
            return [null, null];
        }
    }

    /**
     * A notice about the charge of an order, read from the purchase unit or the capture that carries its amount.
     *
     * @param  array<mixed>  $charge
     */
    private function chargeEvent(string $id, string $type, mixed $orderId, array $charge): PaymentEvent
    {
        if (! is_string($orderId)) {
            throw new InvalidValueException('payments.invalid_webhook');
        }

        $parts = is_string($charge['custom_id'] ?? null) ? explode(':', $charge['custom_id']) : [];
        [$businessId, $paymentId] = $this->ownReferences(count($parts) === 2 ? $parts[0] : null, count($parts) === 2 ? $parts[1] : null);
        $amount = is_array($charge['amount'] ?? null) ? $charge['amount'] : [];
        $currency = $amount['currency_code'] ?? null;

        return new PaymentEvent('paypal', $id, $type, $orderId, $businessId, $paymentId, is_string($currency) ? $currency : null, GatewayMoney::cents($amount['value'] ?? null));
    }

    /**
     * The identifiers Archivum sent in the custom_id of the purchase unit; both must be valid or neither is used.
     *
     * @return array{?BusinessId, ?PaymentId}
     */
    private function ownReferences(?string $businessId, ?string $paymentId): array
    {
        try {
            return [new BusinessId($businessId ?? ''), new PaymentId($paymentId ?? '')];
        } catch (InvalidValueException) {
            return [null, null];
        }
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     * @param  list<int>  $answers  error statuses that answer the request instead of showing PayPal unavailable
     */
    private function send(Closure $request, array $answers = []): Response
    {
        $cacheKey = 'payments:paypal:token:'.hash('sha256', config('app.env')."\n".$this->baseUrl."\n".$this->clientId);

        try {
            $token = $this->accessToken($cacheKey);
            $response = $request($this->authenticatedRequest($token));

            if ($response->status() === 401) {
                $this->discardRejectedToken($cacheKey, $token);
                $token = $this->accessToken($cacheKey);
                $response = $request($this->authenticatedRequest($token));
                if ($response->status() === 401) {
                    $this->discardRejectedToken($cacheKey, $token);
                }
            }
        } catch (ConnectionException) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        if (! $response->successful() && ! $this->declined($response) && ! in_array($response->status(), $answers, true)) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        return $response;
    }

    private function authenticatedRequest(string $token): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)->withToken($token)->acceptJson()->asJson()->timeout($this->timeout)->connectTimeout($this->connectTimeout)->withoutRedirecting();
    }

    private function accessToken(string $cacheKey): string
    {
        $cached = $this->cachedAccessToken($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $response = $this->timedRequest('oauth_token', fn (): Response => Http::baseUrl($this->baseUrl)->withBasicAuth($this->clientId, $this->clientSecret)->acceptJson()->asForm()->timeout($this->timeout)->connectTimeout($this->connectTimeout)->withoutRedirecting()->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']));
        if (! $response->successful()) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $token = $this->string($response->json('access_token'));
        $expiresIn = $response->json('expires_in');
        if (is_int($expiresIn) && $expiresIn > 1) {
            $margin = max(1, min(60, intdiv($expiresIn, 10)));
            Cache::put($cacheKey, Crypt::encryptString($token), $expiresIn - $margin);
        }

        return $token;
    }

    private function cachedAccessToken(string $cacheKey): ?string
    {
        $cached = Cache::get($cacheKey);
        if (! is_string($cached)) {
            return null;
        }

        try {
            return Crypt::decryptString($cached);
        } catch (DecryptException) {
            return null;
        }
    }

    private function discardRejectedToken(string $cacheKey, string $token): void
    {
        if ($this->cachedAccessToken($cacheKey) === $token) {
            Cache::forget($cacheKey);
        }
    }

    /** @param  Closure(): Response  $request */
    private function timedRequest(string $operation, Closure $request): Response
    {
        $started = hrtime(true);

        try {
            return $request();
        } finally {
            Log::info('PayPal request duration.', [
                'operation' => $operation,
                'duration_ms' => round((hrtime(true) - $started) / 1_000_000, 1),
            ]);
        }
    }

    private function declined(Response $response): bool
    {
        return in_array($response->status(), [402, 422], true) && in_array($response->json('details.0.issue'), ['INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED', 'PAYER_CANNOT_PAY', 'PAYMENT_DENIED'], true);
    }

    private function captureResult(Response $response, ChargeReference $reference, bool $abandon = false): ChargeResult
    {
        if ($response->json('id') !== $reference->providerReference) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $this->validatePurchaseUnits($response);
        $captures = $response->json('purchase_units.0.payments.captures');

        if (! is_array($captures) || count($captures) !== 1 || ! is_array($captures[0] ?? null)) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $capture = $captures[0];
        $this->validateAmount($capture['amount'] ?? null, $reference->chargedAmount);
        $captureId = $this->string($capture['id'] ?? null);
        $status = match ($capture['status'] ?? null) {
            'COMPLETED' => PaymentStatus::Succeeded,
            'DECLINED', 'FAILED' => $abandon ? PaymentStatus::Expired : PaymentStatus::Failed,
            'PENDING' => PaymentStatus::Pending,
            default => $this->unknownStatus($reference->paymentId),
        };

        return new ChargeResult($reference->providerReference, $status, 'USD', $reference->chargedAmount, checkoutReference: $reference->providerReference, captureReference: $captureId);
    }

    private function validatePurchaseUnits(Response $response): void
    {
        $units = $response->json('purchase_units');

        if (! is_array($units) || count($units) !== 1) {
            throw new GatewayUnavailableException('payments.unavailable');
        }
    }

    private function validateAmount(mixed $amount, int $expected): void
    {
        if (! is_array($amount) || ($amount['currency_code'] ?? null) !== 'USD' || GatewayMoney::cents($amount['value'] ?? null) !== $expected) {
            throw new InvalidValueException('payments.invalid_amount');
        }
    }

    private function string(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        return $value;
    }

    private function idempotencyKey(string $id, string $operation): string
    {
        return substr(hash('sha256', $id.':'.$operation), 0, 32);
    }

    private function unknownStatus(string $paymentId): PaymentStatus
    {
        Log::warning('Unknown payment status received from gateway.', ['gateway' => 'paypal', 'payment_id' => $paymentId]);

        return PaymentStatus::Pending;
    }

    private function unknownRefundStatus(string $refundId): string
    {
        Log::warning('Unknown refund status received from gateway.', ['gateway' => 'paypal', 'refund_id' => $refundId]);

        return 'pending';
    }
}
