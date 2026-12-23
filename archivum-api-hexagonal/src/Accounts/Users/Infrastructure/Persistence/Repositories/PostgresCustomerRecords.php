<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Persistence\Repositories;

use Closure;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Users\Application\Contracts\CustomerBusinesses;
use Src\Accounts\Users\Domain\Contracts\CustomerRecords;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Catalog\Reviews\Infrastructure\Jobs\SummarizePerfumeReviewsJob;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class PostgresCustomerRecords implements CustomerRecords
{
    /** Receive the businesses of an account and the transaction that reaches the rows of one of them. */
    public function __construct(private CustomerBusinesses $businesses, private BusinessTransaction $transaction) {}

    public function inEachBusiness(UserId $userId, Closure $operation): void
    {
        foreach ($this->businesses->of($userId) as $businessId) {
            $this->transaction->run($businessId->value, function () use ($businessId, $userId, $operation): void {
                $customerId = DB::table('customers')->where('business_id', $businessId->value)->where('user_id', $userId->value)->value('id');
                $operation($businessId, (string) $customerId);
            });
        }

        // The setting lasts as long as the transaction of the caller, which goes on without a business.
        $this->transaction->scope(null);
    }

    public function isInUse(string $customerId): bool
    {
        return DB::table('orders')->where('customer_id', $customerId)->whereIn('status', ['pending_payment', 'confirmed', 'ordered', 'ready'])->exists()
            || DB::table('appointments')->where('customer_id', $customerId)->where('status', 'confirmed')->where('starts_at', '>', now())->exists();
    }

    public function inBusiness(UserId $userId, BusinessId $businessId): ?array
    {
        $customer = CustomerModel::query()->where('business_id', $businessId->value)->where('user_id', $userId->value)->first(['id', 'phone', 'whatsapp_consent_at']);

        return $customer === null ? null : [
            'id' => $customer->id,
            'phone' => $customer->phone,
            'whatsAppConsentAt' => $customer->whatsapp_consent_at?->format(DATE_ATOM),
        ];
    }

    public function correctPhone(BusinessId $businessId, string $customerId, ?string $phone, ?bool $acceptsWhatsApp): void
    {
        $customer = CustomerModel::query()->where('business_id', $businessId->value)->findOrFail($customerId);
        $sameNumber = $customer->phone === $phone;

        $consentAt = match (true) {
            $phone === null, $acceptsWhatsApp === false => null,
            // Accepting again keeps the date of the first time.
            $sameNumber && $customer->whatsapp_consent_at !== null => $customer->whatsapp_consent_at,
            $acceptsWhatsApp === true => now(),
            default => null,
        };

        $customer->update(['phone' => $phone, 'whatsapp_consent_at' => $consentAt]);
    }

    public function forgetPhone(string $customerId): void
    {
        DB::table('customers')->where('id', $customerId)->update(['phone' => null, 'whatsapp_consent_at' => null, 'updated_at' => now()]);
    }

    public function forgetReviews(string $customerId): void
    {
        $reviews = DB::table('reviews')->where('customer_id', $customerId);
        $perfumes = (clone $reviews)->distinct()->get(['perfume_id', 'business_id']);
        $reviews->delete();

        // Their summaries can still say what these reviews said, so they are written again without them.
        foreach ($perfumes as $perfume) {
            SummarizePerfumeReviewsJob::dispatch($perfume->perfume_id, $perfume->business_id)->afterCommit();
        }
    }
}
