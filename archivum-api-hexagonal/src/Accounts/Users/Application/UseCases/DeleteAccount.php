<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Application\UseCases;

use SensitiveParameter;
use Src\Accounts\Sessions\Domain\Contracts\TokenRevoker;
use Src\Accounts\Sessions\Domain\Exceptions\AccountNotFoundException;
use Src\Accounts\Users\Domain\Contracts\CustomerRecords;
use Src\Accounts\Users\Domain\Contracts\PasswordHasher;
use Src\Accounts\Users\Domain\Contracts\PasswordResetTokens;
use Src\Accounts\Users\Domain\Contracts\UserRepository;
use Src\Accounts\Users\Domain\Entities\User;
use Src\Accounts\Users\Domain\Exceptions\AccountInUseException;
use Src\Accounts\Users\Domain\Exceptions\InvalidCurrentPasswordException;
use Src\Accounts\Users\Domain\ValueObjects\Email;
use Src\Accounts\Users\Domain\ValueObjects\UserName;
use Src\Shared\Domain\Contracts\AuditTrail;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\AuditAction;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class DeleteAccount
{
    /** The name that the orders and payments of a deleted account show. */
    public const string ANONYMOUS_NAME = 'Cuenta eliminada';

    /** Receive the accounts, what each business keeps of them, the passwords, the sessions, the audit trail and the transaction. */
    public function __construct(
        private UserRepository $users,
        private CustomerRecords $customers,
        private PasswordHasher $passwords,
        private PasswordResetTokens $resetTokens,
        private TokenRevoker $tokens,
        private AuditTrail $audit,
        private TransactionRunner $transaction,
    ) {}

    /**
     * Delete an account that proves its password (Ley 8968): forget its name, email and phones, close its sessions and
     * free its email for a new sign-up. Its reviews leave with it, because their text can tell who wrote them. Its orders and payments stay, linked to a customer without personal data.
     *
     * @throws AccountNotFoundException
     * @throws InvalidCurrentPasswordException
     * @throws AccountInUseException
     */
    public function execute(string $userId, #[SensitiveParameter] string $currentPassword): void
    {
        $id = new UserId($userId);
        $user = $this->users->find($id) ?? throw AccountNotFoundException::create();

        if (! $this->passwords->check($currentPassword, $user->passwordHash)) {
            throw InvalidCurrentPasswordException::create();
        }

        // Nobody knows this password, so the account never signs in again. The address is reserved and receives no mail.
        $anonymous = User::reconstitute(
            $id,
            new UserName(self::ANONYMOUS_NAME),
            new Email("eliminada-{$id->value}@archivum.invalid"),
            $this->passwords->hash(bin2hex(random_bytes(32))),
        );

        $this->transaction->run(function () use ($id, $anonymous): void {
            $this->customers->inEachBusiness($id, function (BusinessId $businessId, string $customerId): void {
                if ($this->customers->isInUse($customerId)) {
                    throw AccountInUseException::create();
                }

                $this->customers->forgetPhone($customerId);
                $this->customers->forgetReviews($customerId);
                $this->audit->record($businessId, AuditAction::AccountDeleted, 'customer', $customerId, null, null);
            });

            $this->resetTokens->revoke($id);
            $this->tokens->revokeAll($id);
            $this->users->save($anonymous);
        });
    }
}
