<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Application\UseCases;

use SensitiveParameter;
use Src\Accounts\Sessions\Domain\Exceptions\AccountNotFoundException;
use Src\Accounts\Users\Application\DTOs\CorrectCustomerDataCommand;
use Src\Accounts\Users\Domain\Contracts\CustomerRecords;
use Src\Accounts\Users\Domain\Contracts\PasswordHasher;
use Src\Accounts\Users\Domain\Contracts\PasswordResetTokens;
use Src\Accounts\Users\Domain\Contracts\UserRepository;
use Src\Accounts\Users\Domain\Entities\User;
use Src\Accounts\Users\Domain\Exceptions\InvalidCurrentPasswordException;
use Src\Accounts\Users\Domain\Exceptions\NotACustomerOfBusinessException;
use Src\Accounts\Users\Domain\ValueObjects\Email;
use Src\Accounts\Users\Domain\ValueObjects\UserName;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class CorrectCustomerData
{
    public function __construct(
        private UserRepository $users,
        private CustomerRecords $customers,
        private PasswordHasher $passwords,
        private PasswordResetTokens $resetTokens,
        private TransactionRunner $transaction,
    ) {}

    public function execute(string $userId, #[SensitiveParameter] CorrectCustomerDataCommand $command): void
    {
        $id = new UserId($userId);

        $this->transaction->run(function () use ($id, $command): void {
            $user = $this->users->find($id, forUpdate: true) ?? throw AccountNotFoundException::create();
            $name = $command->name === null ? $user->name : new UserName($command->name);
            $email = $command->email === null ? $user->email : new Email($command->email);
            $emailChanged = $email->value !== $user->email->value;

            if ($emailChanged && ($command->currentPassword === null || ! $this->passwords->check($command->currentPassword, $user->passwordHash))) {
                throw InvalidCurrentPasswordException::create();
            }

            $phones = $command->phones;
            if ($phones !== []) {
                $this->customers->inEachBusiness($id, function (BusinessId $businessId, string $customerId) use (&$phones): void {
                    if ($customerId !== '' && array_key_exists($businessId->value, $phones)) {
                        ['phone' => $phone, 'acceptsWhatsApp' => $acceptsWhatsApp] = $phones[$businessId->value];
                        $this->customers->correctPhone($businessId, $customerId, $phone, $acceptsWhatsApp);
                        unset($phones[$businessId->value]);
                    }
                });
            }

            if ($phones !== []) {
                throw NotACustomerOfBusinessException::create();
            }

            if ($emailChanged) {
                // Password reset tokens are keyed by email. Clear the old address before releasing it.
                $this->resetTokens->revoke($id);
            }

            if ($emailChanged || $name->value !== $user->name->value) {
                $this->users->save(User::reconstitute($id, $name, $email, $user->passwordHash));
            }
        });
    }
}
