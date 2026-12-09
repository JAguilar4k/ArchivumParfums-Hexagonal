<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Application\UseCases;

use Src\Accounts\Sessions\Application\Contracts\StaffMemberships;
use Src\Accounts\Sessions\Application\DTOs\StaffMembership;
use Src\Accounts\Sessions\Application\DTOs\StartedSession;
use Src\Accounts\Sessions\Application\DTOs\StartSessionCommand;
use Src\Accounts\Sessions\Domain\Contracts\TokenIssuer;
use Src\Accounts\Sessions\Domain\Exceptions\InvalidCredentialsException;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Domain\Contracts\PasswordHasher;
use Src\Accounts\Users\Domain\Contracts\PlatformAdmins;
use Src\Accounts\Users\Domain\Contracts\UserRepository;
use Src\Accounts\Users\Domain\ValueObjects\Email;

final readonly class StartSession
{
    /** Receive the user repository, the password hashing, the token, the staff memberships and the platform administrators ports. */
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwords,
        private TokenIssuer $tokens,
        private StaffMemberships $memberships,
        private PlatformAdmins $platformAdmins,
    ) {}

    /**
     * Issue a token for the device, with the abilities of the role of the account, when the credentials belong to one.
     *
     * @throws InvalidCredentialsException
     */
    public function execute(StartSessionCommand $command): StartedSession
    {
        $user = $this->users->findByEmail(new Email($command->email));

        // Checked even without an account, so the response time does not tell which emails exist.
        $passwordMatches = $this->passwords->check($command->password, $user?->passwordHash);

        if ($user === null || ! $passwordMatches) {
            throw InvalidCredentialsException::create();
        }

        return $this->memberships->withLockedMembership($user->id, function (?StaffMembership $membership) use ($user, $command): StartedSession {
            $role = AccountRole::resolve($this->platformAdmins->includes($user->id), $membership?->role);
            $token = $this->tokens->issue($user->id, $command->deviceName, Ability::namesGrantedTo($role, $membership->abilities ?? []));

            return new StartedSession($token->plainTextToken, $token->expiresAt->format(DATE_ATOM));
        });
    }
}
