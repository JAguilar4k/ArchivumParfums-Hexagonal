<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Application\UseCases;

use Src\Accounts\Users\Domain\Exceptions\EmailAlreadyRegisteredException;
use Src\Businesses\Members\Application\Contracts\StaffAccounts;
use Src\Businesses\Members\Application\DTOs\AddMemberCommand;
use Src\Businesses\Members\Application\DTOs\MemberProfile;
use Src\Businesses\Members\Application\DTOs\RegisterMemberCommand;
use Src\Shared\Domain\Contracts\AuditTrail;
use Src\Shared\Domain\Contracts\BusinessAccessLock;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\AuditAction;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class RegisterMember
{
    /** Receive the port that opens accounts, the use case that adds an account to a staff, the audit trail and the transaction. */
    public function __construct(
        private StaffAccounts $accounts,
        private AddMember $addMember,
        private AuditTrail $audit,
        private TransactionRunner $transaction,
        private ResolveMemberRole $roles,
        private BusinessAccessLock $access,
    ) {}

    /**
     * Open the account of a new person and add it to the staff. An email already registered is refused, whoever
     * owns it: a customer does not become staff by the decision of a third party. The account, the membership and the
     * entry of the audit trail are saved together or not at all.
     *
     * @throws EmailAlreadyRegisteredException
     */
    public function execute(RegisterMemberCommand $command): MemberProfile
    {
        return $this->transaction->run(function () use ($command): MemberProfile {
            $businessId = new BusinessId($command->businessId);
            $this->access->lock($businessId);
            $role = $this->roles->execute($businessId, $command->role, $command->businessRoleId);
            $userId = $this->accounts->open($command->name, $command->email, $command->password);

            $member = $this->addMember->execute(
                new AddMemberCommand($userId->value, $command->businessId, $command->role, $command->attendsAppointments, $role?->id),
            );

            $this->audit->record($member->businessId, AuditAction::MemberAdded, 'member', $member->id->value, null, [
                'user_id' => $member->userId->value,
                'role' => $member->role->value,
                'business_role_id' => $member->businessRoleId,
                'attends_appointments' => $member->attendsAppointments,
                'is_active' => $member->isActive,
            ]);

            return new MemberProfile(
                $member->id->value,
                $command->name,
                mb_strtolower(trim($command->email)),
                $member->role,
                $member->attendsAppointments,
                $member->isActive,
                $member->businessRoleId,
                $role?->name,
            );
        });
    }
}
