<?php

declare(strict_types=1);

namespace Database\Factories;

use Database\Factories\Concerns\CreatesRowsOfABusiness;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;

/**
 * @extends Factory<MemberModel>
 */
final class MemberFactory extends Factory
{
    use CreatesRowsOfABusiness {
        configure as private scopeToBusiness;
    }

    protected $model = MemberModel::class;

    public function configure(): static
    {
        return $this->scopeToBusiness()->afterMaking(function (MemberModel $member): void {
            if ($member->role === MemberRole::Staff->value && $member->business_role_id === null) {
                $member->business_role_id = DB::table('business_roles')->where('business_id', $member->business_id)
                    ->where('name', BusinessRole::DEFAULT_NAME)->soleValue('id');
            }
        });
    }

    /**
     * Default state of a fictitious member of the staff who does not attend appointments.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => BusinessModel::factory(),
            'user_id' => UserModel::factory(),
            'role' => MemberRole::Staff->value,
            'attends_appointments' => false,
        ];
    }

    /** Make the member an owner of the business. */
    public function owner(): static
    {
        return $this->state(['role' => MemberRole::Owner->value]);
    }

    /** Make the member staff of the business, without the permissions of an owner. */
    public function staff(): static
    {
        return $this->state(['role' => MemberRole::Staff->value]);
    }
}
