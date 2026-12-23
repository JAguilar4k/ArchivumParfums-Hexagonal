<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Response as ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Src\Accounts\Sessions\Application\DTOs\CurrentAccount;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Sessions\Infrastructure\Http\Resources\CurrentAccountResource;
use Src\Accounts\Users\Application\UseCases\CorrectCustomerData;
use Src\Accounts\Users\Application\UseCases\DeleteAccount;
use Src\Accounts\Users\Application\UseCases\ExportCustomerData;
use Src\Accounts\Users\Application\UseCases\RegisterCustomerWithConsent;
use Src\Accounts\Users\Domain\Exceptions\EmailAlreadyRegisteredException;
use Src\Accounts\Users\Domain\Exceptions\InvalidCurrentPasswordException;
use Src\Accounts\Users\Domain\Exceptions\NotACustomerOfBusinessException;
use Src\Accounts\Users\Infrastructure\Http\Requests\DestroyAccount;
use Src\Accounts\Users\Infrastructure\Http\Requests\StoreAccountRequest;
use Src\Accounts\Users\Infrastructure\Http\Requests\UpdateCustomerData;
use Src\Accounts\Users\Infrastructure\Tenancy\CustomerBusinessContext;
use Src\Catalog\Reviews\Infrastructure\Http\Resources\CustomerReview;
use Src\Decants\Packs\Infrastructure\Http\Resources\CustomerPack;
use Src\Sales\Orders\Infrastructure\Http\Resources\OrderResource;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\CustomerAppointmentResource;
use Src\Scheduling\Waitlist\Infrastructure\Http\Resources\CustomerWaitlistEntry;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class AccountController
{
    /**
     * Register a customer and answer its public data. It does not sign in: the client calls POST /sesiones next.
     *
     * @throws ValidationException
     */
    public function store(StoreAccountRequest $request, RegisterCustomerWithConsent $registerCustomer): JsonResponse
    {
        try {
            $user = $registerCustomer->execute($request->toCommand(), config()->string('archivum.privacy_notice_version'));
        } catch (EmailAlreadyRegisteredException $exception) {
            throw ValidationException::withMessages(['correo' => __($exception->translationKey())]);
        }

        // A new account has no row in members, so it is always a customer without a business.
        $account = new CurrentAccount($user->id->value, $user->name->value, $user->email->value, AccountRole::Customer, null);

        return new CurrentAccountResource($account)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED)
            ->header('Location', route('accounts.current.show'));
    }

    /** Download the customer's account and history across their stores. */
    #[ApiResponse(200, 'Archivo JSON con los datos de la cuenta y su historial por tienda.')]
    public function export(Request $request, CustomerBusinessContext $context): JsonResponse
    {
        app()->instance(BusinessContext::class, $context);
        $data = app(ExportCustomerData::class)->execute($context, (string) $request->user()?->getAuthIdentifier(), now()->toDateTimeImmutable());
        $account = $data['account'];
        $businesses = [];

        foreach ($data['businesses'] as $business) {
            $payments = [];
            foreach ($business['payments'] as $payment) {
                $payments[] = [
                    'id' => $payment['id'],
                    /** @var string|null */
                    'pedido_id' => $payment['orderId'],
                    /** @var string|null */
                    'paquete_id' => $payment['packId'],
                    'proposito' => match ($payment['purpose']) {
                        'deposit' => 'deposito', 'balance' => 'saldo', default => 'total',
                    },
                    'monto' => $payment['amount'],
                    /** @var string|null */
                    'moneda_cobrada' => $payment['currency'],
                    /** @var int|null */
                    'monto_cobrado' => $payment['chargedAmount'],
                    'monto_reembolsado' => $payment['refundedAmount'],
                    'pasarela' => $payment['gateway'],
                    'estado' => match ($payment['status']) {
                        'succeeded' => 'confirmado', 'failed' => 'fallido', 'expired' => 'vencido',
                        'refunded' => 'reembolsado', 'partially_refunded' => 'reembolsado_parcialmente', default => 'pendiente',
                    },
                    'creado_en' => $payment['createdAt'],
                ];
            }

            $notices = [];
            foreach ($business['notices'] as $notice) {
                $notices[] = [
                    'id' => $notice['id'], 'tipo' => $notice['type'], 'referencia_id' => $notice['reference'],
                    'titulo' => $notice['title'], 'cuerpo' => $notice['body'],
                    /** @var string|null */
                    'leido_en' => $notice['readAt'],
                    'creado_en' => $notice['createdAt'],
                ];
            }

            $businesses[] = [
                'id' => $business['id'],
                'nombre' => $business['name'],
                /** @var string|null */
                'telefono' => $business['phone'],
                /** @var string|null */
                'whatsapp_aceptado_en' => $business['whatsAppConsentAt'],
                'citas' => CustomerAppointmentResource::collection($business['appointments']),
                'lista_de_espera' => CustomerWaitlistEntry::collection($business['waitlist']),
                'pedidos' => OrderResource::collection($business['orders']),
                'pagos' => $payments,
                'paquetes_comprados' => CustomerPack::collection($business['packs']),
                'avisos' => $notices,
                'resenas' => CustomerReview::collection($business['reviews']),
            ];
        }

        return response()->json([
            'cuenta' => [
                'id' => $account['id'], 'nombre' => $account['name'], 'correo' => $account['email'],
                /** @var string|null */
                'privacidad_aceptada_en' => $account['acceptedAt'],
                /** @var string|null */
                'version_aviso_privacidad' => $account['noticeVersion'],
            ],
            'tiendas' => $businesses,
        ], 200, [
            'Content-Disposition' => 'attachment; filename="mis-datos.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Correct the account details, the store phones and the consent of each one to receive notices by WhatsApp of the
     * signed-in customer. Changing the email requires the current password.
     *
     * @throws ValidationException
     */
    public function update(UpdateCustomerData $request, CorrectCustomerData $correctCustomerData): Response
    {
        try {
            $correctCustomerData->execute((string) $request->user()?->getAuthIdentifier(), $request->toCommand());
        } catch (InvalidCurrentPasswordException $exception) {
            throw ValidationException::withMessages(['contrasena_actual' => __($exception->translationKey())]);
        } catch (EmailAlreadyRegisteredException $exception) {
            throw ValidationException::withMessages(['correo' => __($exception->translationKey())]);
        } catch (NotACustomerOfBusinessException $exception) {
            throw ValidationException::withMessages(['telefonos' => __($exception->translationKey())]);
        }

        return response()->noContent();
    }

    /**
     * Delete the account of the customer of the session, who proves the password. Their orders and payments stay without
     * personal data. A wrong password answers 422 in its field, and an order in progress or an appointment to come, 409.
     *
     * @throws ValidationException
     */
    public function destroy(DestroyAccount $request, DeleteAccount $deleteAccount): Response
    {
        try {
            $deleteAccount->execute((string) $request->user()?->getAuthIdentifier(), $request->json()->getString('contrasena_actual'));
        } catch (InvalidCurrentPasswordException $exception) {
            throw ValidationException::withMessages(['contrasena_actual' => __($exception->translationKey())]);
        }

        return response()->noContent();
    }
}
