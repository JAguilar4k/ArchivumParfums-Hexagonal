<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Application\UseCases;

use DateTimeImmutable;
use Src\Accounts\Sessions\Domain\Exceptions\AccountNotFoundException;
use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Accounts\Users\Domain\Contracts\CustomerRecords;
use Src\Accounts\Users\Domain\Contracts\PrivacyConsents;
use Src\Accounts\Users\Domain\Contracts\UserRepository;
use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Catalog\Reviews\Application\Contracts\CustomerReviews;
use Src\Catalog\Reviews\Application\DTOs\ReviewView;
use Src\Decants\Packs\Application\Contracts\DecantPackReader;
use Src\Decants\Packs\Application\DTOs\PurchasedPackView;
use Src\Payments\Payments\Application\Contracts\CustomerPayments;
use Src\Sales\Orders\Application\Contracts\OrderSearch;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Scheduling\Appointments\Application\Contracts\CustomerAppointments;
use Src\Scheduling\Appointments\Application\DTOs\AppointmentView;
use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Application\DTOs\WaitlistEntryView;
use Src\Shared\Domain\Contracts\CustomerNoticeReader;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

/**
 * @phpstan-import-type PaymentView from CustomerPayments
 * @phpstan-import-type NoticeView from CustomerNoticeReader
 */
final readonly class ExportCustomerData
{
    public function __construct(
        private UserRepository $users,
        private BusinessRepository $stores,
        private PrivacyConsents $privacy,
        private CustomerRecords $customers,
        private CustomerAppointments $appointments,
        private CustomerWaitlistEntries $waitlist,
        private OrderSearch $orders,
        private CustomerPayments $payments,
        private DecantPackReader $packs,
        private CustomerNoticeReader $notices,
        private CustomerReviews $reviews,
    ) {}

    /**
     * @return array{account: array{id: string, name: string, email: string, acceptedAt: string|null, noticeVersion: string|null}, businesses: list<array{id: string, name: string, phone: string|null, whatsAppConsentAt: string|null, appointments: list<AppointmentView>, waitlist: list<WaitlistEntryView>, orders: list<Order>, payments: list<PaymentView>, packs: list<PurchasedPackView>, notices: list<NoticeView>, reviews: list<ReviewView>}>}
     */
    public function execute(CustomerBusinessScope $scope, string $userId, DateTimeImmutable $at): array
    {
        $id = new UserId($userId);
        $user = $this->users->find($id) ?? throw AccountNotFoundException::create();

        $businesses = $scope->eachBusiness(function (BusinessId $businessId) use ($id, $at): ?array {
            $customer = $this->customers->inBusiness($id, $businessId);
            if ($customer === null) {
                return null;
            }

            return [
                'id' => $businessId->value,
                'name' => $this->stores->find($businessId)->name->value ?? '',
                'phone' => $customer['phone'],
                'whatsAppConsentAt' => $customer['whatsAppConsentAt'],
                'appointments' => $this->appointments->of($id->value),
                'waitlist' => $this->waitlist->of($id->value),
                'orders' => $this->orders->ofAccount($id->value),
                'payments' => $this->payments->of($customer['id']),
                'packs' => $this->packs->ofAccount($id->value, $at),
                'notices' => $this->notices->of($customer['id']),
                'reviews' => $this->reviews->of($customer['id']),
            ];
        });

        return [
            'account' => ['id' => $id->value, 'name' => $user->name->value, 'email' => $user->email->value, ...$this->privacy->acceptedBy($id)],
            'businesses' => array_values(array_filter($businesses)),
        ];
    }
}
