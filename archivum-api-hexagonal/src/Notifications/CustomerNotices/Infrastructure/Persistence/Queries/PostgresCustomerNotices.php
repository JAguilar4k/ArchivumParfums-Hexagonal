<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Accounts\Users\Infrastructure\Persistence\Queries\CustomerHistoryPagination;
use Src\Notifications\CustomerNotices\Application\Contracts\CustomerNotices;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticePage;
use Src\Notifications\CustomerNotices\Application\DTOs\NoticeView;
use Src\Notifications\CustomerNotices\Infrastructure\Persistence\Models\CustomerNoticeModel;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class PostgresCustomerNotices implements CustomerNotices
{
    public function __construct(private BusinessContext $business, private CustomerHistoryPagination $history) {}

    public function page(CustomerBusinessScope $scope, string $userId, bool $unreadOnly, int $page, int $perPage): NoticePage
    {
        $result = $this->history->page(
            $scope,
            fn (): Builder => $this->withBusiness($this->ownedBy($userId))
                ->when($unreadOnly, fn (Builder $query): Builder => $query->whereNull('customer_notifications.read_at')),
            fn (array $rows): array => array_map($this->view(...), $rows),
            'created_at',
            'desc',
            $page,
            $perPage,
        );

        return new NoticePage($result['items'], $result['total'], $page, $perPage);
    }

    public function markAsRead(string $noticeId, string $userId, string $readAt): ?NoticeView
    {
        $notice = $this->ownedBy($userId)->whereKey($noticeId);
        (clone $notice)->whereNull('read_at')->update(['read_at' => $readAt]);

        $row = $this->withBusiness($notice)->first();

        return $row === null ? null : $this->view($row);
    }

    public function markAllAsRead(string $userId, string $readAt): void
    {
        $this->ownedBy($userId)->whereNull('read_at')->update(['read_at' => $readAt]);
    }

    /** @return Builder<CustomerNoticeModel> */
    private function ownedBy(string $userId): Builder
    {
        $businessId = $this->business->current()->value;

        return CustomerNoticeModel::query()
            ->where('customer_notifications.business_id', $businessId)
            ->whereIn('customer_notifications.customer_id', DB::table('customers')->select('id')
                ->where('business_id', $businessId)->where('user_id', $userId));
    }

    /**
     * @param  Builder<CustomerNoticeModel>  $query
     * @return Builder<CustomerNoticeModel>
     */
    private function withBusiness(Builder $query): Builder
    {
        return $query->join('businesses', 'businesses.id', '=', 'customer_notifications.business_id')
            ->select([
                'customer_notifications.id', 'customer_notifications.business_id', 'customer_notifications.notice_type',
                'customer_notifications.title', 'customer_notifications.body', 'customer_notifications.created_at',
                'customer_notifications.read_at', 'businesses.name as business_name', 'businesses.slug as business_slug',
            ]);
    }

    private function view(CustomerNoticeModel $row): NoticeView
    {
        return new NoticeView(
            (string) $row->getAttribute('id'),
            (string) $row->getAttribute('notice_type'),
            (string) $row->getAttribute('title'),
            (string) $row->getAttribute('body'),
            (string) $row->getAttribute('business_id'),
            (string) $row->getAttribute('business_name'),
            (string) $row->getAttribute('business_slug'),
            (new DateTimeImmutable((string) $row->getAttribute('created_at')))->format(DATE_ATOM),
            $row->getAttribute('read_at') === null ? null : (new DateTimeImmutable((string) $row->getAttribute('read_at')))->format(DATE_ATOM),
        );
    }
}
