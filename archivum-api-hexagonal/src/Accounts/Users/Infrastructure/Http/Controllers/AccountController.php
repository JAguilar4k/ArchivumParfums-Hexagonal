<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Src\Accounts\Sessions\Application\DTOs\CurrentAccount;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Sessions\Infrastructure\Http\Resources\CurrentAccountResource;
use Src\Accounts\Users\Application\UseCases\DeleteAccount;
use Src\Accounts\Users\Application\UseCases\RegisterCustomerWithConsent;
use Src\Accounts\Users\Domain\Exceptions\EmailAlreadyRegisteredException;
use Src\Accounts\Users\Domain\Exceptions\InvalidCurrentPasswordException;
use Src\Accounts\Users\Infrastructure\Http\Requests\DestroyAccount;
use Src\Accounts\Users\Infrastructure\Http\Requests\StoreAccountRequest;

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
