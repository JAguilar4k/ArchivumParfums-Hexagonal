<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Persistence\Queries;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class CustomerHistoryPagination
{
    /**
     * RLS allows one business per scan. Pass only candidate keys between scopes, then load the chosen models
     * and their relations in the same business scopes as the original queries.
     *
     * @template TModel of Model
     * @template TItem of object
     *
     * @param  Closure(): Builder<TModel>  $query
     * @param  Closure(list<TModel>): list<TItem>  $map
     * @param  'asc'|'desc'  $direction
     * @return array{items: list<TItem>, total: int}
     */
    public function page(
        CustomerBusinessScope $scope,
        Closure $query,
        Closure $map,
        string $dateColumn,
        string $direction,
        int $page,
        int $perPage,
    ): array {
        $counts = [];
        foreach ($scope->eachBusiness(fn (BusinessId $business): array => [$business->value, $query()->count()]) as [$business, $count]) {
            if ($count > 0) {
                $counts[$business] = $count;
            }
        }

        $total = array_sum($counts);
        if ($total === 0 || $page - 1 > intdiv($total - 1, $perPage)) {
            return ['items' => [], 'total' => $total];
        }

        $offset = ($page - 1) * $perPage;
        $pageSize = min($perPage, $total - $offset);

        if (count($counts) === 1) {
            $parts = $scope->eachBusiness(fn (): array => $map(array_values(
                $this->ordered($query(), $dateColumn, $direction)->offset($offset)->limit($pageSize)->get()->all(),
            )), array_keys($counts));

            return ['items' => $parts[0] ?? [], 'total' => $total];
        }

        // A row past the end of the requested page within its store is also past that end across all stores.
        $parts = $scope->eachBusiness(function () use ($query, $dateColumn, $direction, $offset, $pageSize): array {
            $builder = $this->ordered($query(), $dateColumn, $direction);
            $model = $builder->getModel();

            return $builder->toBase()->select($model->getQualifiedKeyName(), $model->qualifyColumn($dateColumn).' as ordered_at', $model->qualifyColumn('business_id'))
                ->limit($offset + $pageSize)->get()->all();
        }, array_keys($counts));

        $keys = DB::query()
            ->fromRaw('jsonb_to_recordset(cast(? as jsonb)) as candidates(business_id uuid, id uuid, ordered_at timestamptz)', [json_encode(array_merge(...$parts), JSON_THROW_ON_ERROR)])
            ->orderBy('ordered_at', $direction)->orderBy('id', $direction)
            ->offset($offset)->limit($pageSize)->get(['business_id', 'id'])->all();

        $idsByBusiness = [];
        foreach ($keys as $key) {
            $idsByBusiness[(string) $key->business_id][] = (string) $key->id;
        }

        $itemsById = [];
        foreach ($scope->eachBusiness(function (BusinessId $business) use ($query, $map, $idsByBusiness): array {
            $models = array_values($query()->whereKey($idsByBusiness[$business->value])->get()->all());
            $ids = array_map(fn (Model $model): string => (string) $model->getKey(), $models);

            return array_combine($ids, $map($models));
        }, array_keys($idsByBusiness)) as $items) {
            $itemsById += $items;
        }

        $items = [];
        foreach ($keys as $key) {
            $id = (string) $key->id;
            if (isset($itemsById[$id])) {
                $items[] = $itemsById[$id];
            }
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  'asc'|'desc'  $direction
     * @return Builder<TModel>
     */
    private function ordered(Builder $query, string $dateColumn, string $direction): Builder
    {
        $model = $query->getModel();

        return $query->orderBy($model->qualifyColumn($dateColumn), $direction)->orderBy($model->getQualifiedKeyName(), $direction);
    }
}
