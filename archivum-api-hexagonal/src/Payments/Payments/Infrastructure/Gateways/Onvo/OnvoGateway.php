<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Gateways\Onvo;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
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
use Src\Payments\Payments\Domain\ValueObjects\RefundRequest;
use Src\Payments\Payments\Domain\ValueObjects\RefundResult;
use Src\Payments\Payments\Infrastructure\Gateways\GatewayMoney;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class OnvoGateway implements PaymentGateway
{
    /** Notices about the charge of a checkout session; the rest, such as subscription renewals, change no payment. */
    private const array CHARGE_EVENTS = ['checkout_session.succeeded', 'payment_intent.succeeded', 'payment_intent.failed', 'payment_intent.processing'];

    /** How many seconds the time of a signature may be away from the server's clock, as ONVO documents. */
    private const int SIGNATURE_TOLERANCE = 300;

    public function __construct(
        private string $secretKey,
        private string $returnUrl,
        private string $cancelUrl,
        private string $webhookSecret = '',
        private int $timeout = 10,
        private int $connectTimeout = 3,
    ) {
        if (! str_starts_with($secretKey, 'onvo_test_') || $timeout <= 0 || $connectTimeout <= 0) {
            throw new InvalidValueException('payments.invalid_configuration');
        }
    }

    public function supportedMethods(): array
    {
        return [PaymentMethod::Card, PaymentMethod::SinpeMobile];
    }

    public function create(ChargeRequest $request): ChargeResult
    {
        $this->validateCharge($request);
        $amount = GatewayMoney::colonesToMinor($request->amount);
        $response = $this->send(fn (PendingRequest $http): Response => $http->post('/checkout/sessions/one-time-link', [
            'lineItems' => [['quantity' => 1, 'unitAmount' => $amount, 'currency' => 'CRC', 'description' => $request->paymentId]],
            'paymentMethodTypes' => [$request->method === PaymentMethod::SinpeMobile ? 'mobile_number' : 'card'],
            'metadata' => ['paymentId' => $request->paymentId, 'businessId' => $request->businessId],
            'redirectUrl' => $this->returnUrl,
            'cancelUrl' => $this->cancelUrl,
        ]), answersRefusals: true);

        if (! $response->successful()) {
            $code = $response->json('code');
            Log::warning('ONVO refused checkout creation.', [
                'http_status' => $response->status(),
                'error_code' => is_string($code) && preg_match('/\A(?!onvo_(?:test|live)_)[a-z][a-z0-9._-]{0,79}\z/i', $code) === 1 ? $code : null,
            ]);

            if (in_array($response->status(), [400, 402, 422], true)) {
                return new ChargeResult($request->paymentId, PaymentStatus::Failed, 'CRC', $request->amount);
            }

            throw new GatewayUnavailableException('payments.unavailable');
        }

        $reference = $this->string($response->json('id'));
        $url = $this->string($response->json('url'));

        $this->requireTestMode($response, required: false);
        $this->validateOptionalAmount($response, $amount, 'amountTotal');

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! str_ends_with((string) parse_url($url, PHP_URL_HOST), '.onvopay.com')) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $intent = $response->json('paymentIntentId');

        return new ChargeResult($reference, PaymentStatus::Pending, 'CRC', $request->amount, $url, $reference, is_string($intent) && $intent !== '' ? $intent : null);
    }

    public function validateCharge(ChargeRequest $request): void
    {
        GatewayMoney::colonesToMinor($request->amount);

        if (! in_array($request->method, $this->supportedMethods(), true)) {
            throw new InvalidValueException('payments.unsupported_method');
        }
    }

    public function status(ChargeReference $reference): ChargeResult
    {
        $sessionId = $this->sessionId($reference);
        $session = $this->checkout($reference, $sessionId);
        $intentId = $this->checkoutIntentId($session);
        $expired = $session->json('status') === 'expired';

        if ($intentId === null) {
            return $this->chargeResult($reference, $sessionId, null, $expired ? PaymentStatus::Expired : PaymentStatus::Pending);
        }

        $intent = $this->intent($reference, $intentId);
        $status = match ($intent->json('status')) {
            'succeeded' => PaymentStatus::Succeeded,
            'failed' => $expired ? PaymentStatus::Failed : $this->closeCheckout($reference, $sessionId, $intentId, PaymentStatus::Failed)->status,
            'canceled' => $expired ? PaymentStatus::Expired : $this->closeCheckout($reference, $sessionId, $intentId, PaymentStatus::Expired)->status,
            'requires_payment_method' => ($intent->json('confirmationAttempts', 0) > 0 || $intent->json('lastPaymentError') !== null) ? $this->closeCheckout($reference, $sessionId, $intentId, PaymentStatus::Failed)->status : PaymentStatus::Pending,
            'requires_action', 'processing' => PaymentStatus::Pending,
            default => $this->unknownStatus($reference->paymentId),
        };

        return $this->chargeResult($reference, $sessionId, $intentId, $status);
    }

    public function abandon(ChargeReference $reference): ChargeResult
    {
        return $this->closeCheckout($reference, $this->sessionId($reference), $reference->captureReference, PaymentStatus::Expired, allowPending: true);
    }

    /** Close the checkout and verify it and its intent before enabling another payment attempt. */
    private function closeCheckout(ChargeReference $reference, string $sessionId, ?string $intentId, PaymentStatus $closedStatus, bool $allowPending = false): ChargeResult
    {
        try {
            $this->send(fn (PendingRequest $http): Response => $http->withBody('{}', 'application/json')->post('/checkout/sessions/'.rawurlencode($sessionId).'/expire'));
        } catch (GatewayUnavailableException) {
            // A lost response may still have expired the session; verify the remote state below.
        }

        if ($intentId === null) {
            $session = $this->checkout($reference, $sessionId);
            $intentId = $this->checkoutIntentId($session);
            if ($intentId === null) {
                $status = $session->json('status') === 'expired' && $session->json('paymentStatus') !== 'paid'
                    ? $closedStatus
                    : PaymentStatus::Pending;

                return $this->chargeResult($reference, $sessionId, null, $status);
            }
        }

        try {
            $this->send(fn (PendingRequest $http): Response => $http->withBody('{}', 'application/json')->post('/payment-intents/'.rawurlencode($intentId).'/cancel'));
        } catch (GatewayUnavailableException) {
            // Cancellation can lose a race with a successful payment; the authoritative query decides.
        }

        $session = $this->checkout($reference, $sessionId);
        if ($this->checkoutIntentId($session) !== $intentId) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $status = $this->intent($reference, $intentId)->json('status');
        if ($status === 'succeeded') {
            return $this->chargeResult($reference, $sessionId, $intentId, PaymentStatus::Succeeded);
        }

        if ($session->json('status') === 'expired' && in_array($status, ['canceled', 'failed'], true)) {
            return $this->chargeResult($reference, $sessionId, $intentId, $status === 'failed' ? PaymentStatus::Failed : $closedStatus);
        }

        if ($allowPending) {
            return $this->chargeResult($reference, $sessionId, $intentId, PaymentStatus::Pending);
        }

        throw new GatewayUnavailableException('payments.unavailable');
    }

    private function sessionId(ChargeReference $reference): string
    {
        if ($reference->currency !== 'CRC' || $reference->chargedAmount <= 0) {
            throw new InvalidValueException('payments.invalid_amount');
        }

        return $reference->checkoutReference ?? $reference->providerReference;
    }

    private function checkout(ChargeReference $reference, string $sessionId): Response
    {
        $session = $this->send(fn (PendingRequest $http): Response => $http->get('/checkout/sessions/'.rawurlencode($sessionId)));
        $this->requireTestMode($session, required: false);

        if ($session->json('id') !== $sessionId) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        $this->validateOptionalAmount($session, GatewayMoney::colonesToMinor($reference->chargedAmount), 'amountTotal');

        return $session;
    }

    private function checkoutIntentId(Response $session): ?string
    {
        $id = $session->json('paymentIntentId');

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function intent(ChargeReference $reference, string $intentId): Response
    {
        $intent = $this->send(fn (PendingRequest $http): Response => $http->get('/payment-intents/'.rawurlencode($intentId)));
        $this->requireTestMode($intent);

        if ($intent->json('id') !== $intentId || $intent->json('currency') !== 'CRC' || ! $this->sameAmount($intent->json('amount'), GatewayMoney::colonesToMinor($reference->chargedAmount))) {
            throw new InvalidValueException('payments.invalid_amount');
        }

        return $intent;
    }

    private function chargeResult(ChargeReference $reference, string $sessionId, ?string $intentId, PaymentStatus $status): ChargeResult
    {
        return new ChargeResult($reference->providerReference, $status, 'CRC', $reference->chargedAmount, checkoutReference: $sessionId, captureReference: $intentId);
    }

    /** ONVO charged whole colones, so a refund returns its own colones: the earlier refunds do not change it. */
    public function refundAmount(int $amount, int $refundedBefore, ?string $exchangeRate): int
    {
        GatewayMoney::colonesToMinor($amount);

        return $amount;
    }

    /**
     * ONVO does not notify refunds by webhook (its notices are about charges, subscriptions and transfers), so the
     * answer comes from asking for the refund right after creating it, and later from the reconciliation (#96). A clear
     * refusal of ONVO, to find the intent or to create the refund, leaves the refund failed without a reference.
     */
    public function refund(RefundRequest $request): RefundResult
    {
        $amount = GatewayMoney::colonesToMinor($request->chargedAmount);
        $intentId = $request->captureReference;

        if ($intentId === null) {
            $session = $this->send(fn (PendingRequest $http): Response => $http->get('/checkout/sessions/'.rawurlencode($request->providerReference)), answersRefusals: true);
            if ($this->refused($session)) {
                return new RefundResult(null, 'failed');
            }
            $this->requireTestMode($session, required: false);
            $intentId = $this->string($session->json('paymentIntentId'));
        }

        $refundId = $request->providerRefundReference;

        if ($refundId === null) {
            $response = $this->send(fn (PendingRequest $http): Response => $http->post('/refunds', [
                'paymentIntentId' => $intentId,
                'amount' => $amount,
                'description' => $request->refundId,
            ]), answersRefusals: true);

            // ONVO refused the request and created no refund: a declined refund (402), a key it does not accept (401)
            // or an intent it does not know (404) does not change by sending it again, so the refund fails.
            if ($this->refused($response)) {
                return new RefundResult(null, 'failed');
            }

            $refundId = $this->string($response->json('id'));
        }
        try {
            $refund = $this->send(fn (PendingRequest $http): Response => $http->get('/refunds/'.rawurlencode($refundId)));
        } catch (GatewayUnavailableException) {
            return new RefundResult($refundId, 'pending');
        }
        $this->requireTestMode($refund);

        if ($refund->json('id') !== $refundId || $refund->json('paymentIntentId') !== $intentId || ! $this->sameAmount($refund->json('amount'), $amount) || $refund->json('currency') !== 'CRC') {
            throw new InvalidValueException('payments.invalid_amount');
        }

        return new RefundResult($refundId, match ($refund->json('status')) {
            'succeeded' => 'succeeded',
            'failed', 'canceled' => 'failed',
            default => 'pending',
        });
    }

    /**
     * ONVO documents no idempotency key for its requests (docs/payment-gateways.md): a refund whose answer was lost may
     * exist, so it is never sent again and a person checks it in ONVO.
     */
    public function resendsRefunds(): bool
    {
        return false;
    }

    /**
     * ONVO signs each attempt in `X-Onvo-Signature` as `t=<unix seconds>,v1=<hex HMAC-SHA256 of "t.body">` with the
     * endpoint's signing secret. While a secret is being rotated the header carries one `v1` per valid secret, so any
     * of them may match. A signature older or newer than five minutes is refused, so a captured notice cannot be
     * replayed later.
     */
    public function verifyWebhook(string $body, array $headers): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $header = $headers['x-onvo-signature'] ?? '';

        if ($this->webhookSecret === '' || $header === '') {
            return false;
        }

        $time = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $time = $value;
            } elseif ($key === 'v1') {
                $signatures[] = strtolower($value);
            }
        }

        if ($time === null || ! ctype_digit($time) || abs(Carbon::now()->getTimestamp() - (int) $time) > self::SIGNATURE_TOLERANCE) {
            return false;
        }

        $expected = hash_hmac('sha256', $time.'.'.$body, $this->webhookSecret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ONVO sends an event with its own identifier, `id`, its `type` and, in `data.object`, the object it is about. The
     * identifier is the same in every attempt of the event, so it is the notice. A checkout session brings back the
     * metadata Archivum sent and its total; a payment intent carries its own amount, except in the notice of a failed
     * one, which may come without `amount`. Amounts arrive in céntimos and the payment keeps whole colones. A notice
     * that is not about a charge, such as the test that "Test connection" sends from the dashboard, only needs its
     * identifier and type.
     */
    public function parseWebhook(string $body): PaymentEvent
    {
        $event = json_decode($body, true);
        $id = is_array($event) ? ($event['id'] ?? null) : null;
        $type = is_array($event) ? ($event['type'] ?? null) : null;
        $data = is_array($event) ? ($event['data'] ?? null) : null;
        $object = is_array($data) && is_array($data['object'] ?? null) ? $data['object'] : [];

        if (! is_string($id) || ! is_string($type) || ($event['mode'] ?? 'test') !== 'test' || ($object['mode'] ?? 'test') !== 'test') {
            throw new InvalidValueException('payments.invalid_webhook');
        }

        if (! in_array($type, self::CHARGE_EVENTS, true)) {
            return new PaymentEvent('onvo', $id, $type);
        }

        if (! is_string($object['id'] ?? null)) {
            throw new InvalidValueException('payments.invalid_webhook');
        }

        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        [$businessId, $paymentId] = $this->ownReferences($metadata['businessId'] ?? null, $metadata['paymentId'] ?? null);
        $amount = $type === 'checkout_session.succeeded' ? ($object['amountTotal'] ?? null) : ($object['amount'] ?? null);

        return new PaymentEvent('onvo', $id, $type, $object['id'], $businessId, $paymentId,
            is_string($object['currency'] ?? null) ? $object['currency'] : null, is_int($amount) && $amount > 0 && $amount % 100 === 0 ? intdiv($amount, 100) : null,
            reportsFailure: $type === 'payment_intent.failed');
    }

    /**
     * The identifiers Archivum sent in the metadata of the checkout; both must be valid or neither is used.
     *
     * @return array{?BusinessId, ?PaymentId}
     */
    private function ownReferences(mixed $businessId, mixed $paymentId): array
    {
        try {
            return [new BusinessId(is_string($businessId) ? $businessId : ''), new PaymentId(is_string($paymentId) ? $paymentId : '')];
        } catch (InvalidValueException) {
            return [null, null];
        }
    }

    /**
     * ONVO does not document a POST idempotency guarantee, so mutations are never retried here. With $answersRefusals,
     * a clear refusal of the request comes back as its response instead of an unavailable provider.
     *
     * @param  Closure(PendingRequest): Response  $request
     */
    private function send(Closure $request, bool $answersRefusals = false): Response
    {
        try {
            $response = $request(Http::baseUrl('https://api.onvopay.com/v1')->withToken($this->secretKey)->acceptJson()->asJson()->timeout($this->timeout)->connectTimeout($this->connectTimeout)->withoutRedirecting());
        } catch (ConnectionException) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        if (! $response->successful() && $response->status() !== 402 && ! ($answersRefusals && $this->refused($response))) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        return $response;
    }

    /**
     * ONVO answered the request with a client error and did nothing with it. A timeout (408), a conflict (409) or too
     * many requests (429) do not say whether it acted, and neither does an error of its server.
     */
    private function refused(Response $response): bool
    {
        return $response->clientError() && ! in_array($response->status(), [408, 409, 429], true);
    }

    private function string(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        return $value;
    }

    /** Checkout can omit mode; monetary resources must explicitly identify test data. */
    private function requireTestMode(Response $response, bool $required = true): void
    {
        $body = $response->json();

        if (! $required && is_array($body) && ! array_key_exists('mode', $body)) {
            return;
        }

        if ($response->json('mode') !== 'test') {
            throw new GatewayUnavailableException('payments.unavailable');
        }
    }

    private function validateOptionalAmount(Response $response, int $amount, string $field): void
    {
        if (($response->json($field) !== null && ! $this->sameAmount($response->json($field), $amount)) || ($response->json('currency') !== null && $response->json('currency') !== 'CRC')) {
            throw new InvalidValueException('payments.invalid_amount');
        }
    }

    private function sameAmount(mixed $amount, int $expected): bool
    {
        return (is_int($amount) || is_float($amount)) && is_finite((float) $amount) && $amount == $expected;
    }

    private function unknownStatus(string $paymentId): PaymentStatus
    {
        Log::warning('Unknown payment status received from gateway.', ['gateway' => 'onvo', 'payment_id' => $paymentId]);

        return PaymentStatus::Pending;
    }
}
