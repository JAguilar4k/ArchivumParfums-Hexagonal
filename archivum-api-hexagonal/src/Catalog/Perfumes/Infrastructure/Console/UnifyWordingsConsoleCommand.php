<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Infrastructure\Console;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Repositories\EloquentPerfumeRepository;
use Src\Shared\Domain\ValueObjects\WordingKey;
use Src\Shared\Infrastructure\Cache\CatalogVersion;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('archivum:unificar-textos {--dry-run : Muestra los cambios previstos sin guardarlos}')]
final class UnifyWordingsConsoleCommand extends Command
{
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('catalog.unify_wordings_description'));
    }

    public function handle(BusinessTransaction $transaction): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->info(__('catalog.unify_wordings_dry_run'));
        }

        $groups = 0;
        foreach (DB::table('businesses')->orderBy('id')->pluck('id') as $id) {
            $businessId = (string) $id;
            $groups += $transaction->run($businessId, function () use ($businessId, $dryRun): int {
                EloquentPerfumeRepository::lockWordingsOf($businessId);

                if (! $dryRun) {
                    // Variant edits also save the aggregate, so wait for them before changing its notes and tags.
                    DB::table('perfumes')->where('business_id', $businessId)->orderBy('id')->lockForUpdate()->pluck('id');
                }

                $notes = DB::table('perfume_notes')->where('business_id', $businessId);
                $occasions = DB::table('perfume_tags')->where('business_id', $businessId)->where('kind', 'occasion');

                return $this->unify($businessId, $notes, 'note', 'layer', WordingKey::ofNote(...), $dryRun)
                    + $this->unify($businessId, $occasions, 'value', 'kind', WordingKey::ofOccasion(...), $dryRun);
            });
        }

        if ($groups === 0) {
            $this->info(__('catalog.unify_wordings_no_groups'));
        }

        return self::SUCCESS;
    }

    /**
     * @param  'note'|'value'  $column
     * @param  callable(string): WordingKey  $keyOf
     */
    private function unify(string $businessId, Builder $rows, string $column, string $scope, callable $keyOf, bool $dryRun): int
    {
        $counts = (clone $rows)->select($column)->selectRaw('count(DISTINCT perfume_id) as uses')->groupBy($column)
            ->pluck('uses', $column)->map(fn (mixed $count): int => is_numeric($count) ? (int) $count : 0)->all();
        $groups = array_filter(WordingKey::groups($counts, $keyOf), fn (array $uses): bool => count($uses) > 1);
        ksort($groups, SORT_STRING);

        foreach ($groups as $uses) {
            $preferred = WordingKey::preferred($uses);
            $spellings = array_map(strval(...), array_keys($uses));
            sort($spellings, SORT_STRING);
            $this->line(__('catalog.unify_wordings_group', [
                'business' => $businessId,
                'kind' => __($column === 'note' ? 'catalog.unify_wordings_note' : 'catalog.unify_wordings_occasion'),
                'spellings' => OutputFormatter::escape(implode(' / ', $spellings)),
                'preferred' => OutputFormatter::escape($preferred),
            ]));

            if (! $dryRun) {
                $this->rewrite($rows, $column, $scope, $spellings, $preferred);
            }
        }

        if (! $dryRun && $groups !== []) {
            CatalogVersion::changed($businessId);
        }

        return count($groups);
    }

    /**
     * @param  'note'|'value'  $column
     * @param  list<string>  $spellings
     */
    private function rewrite(Builder $rows, string $column, string $scope, array $spellings, string $preferred): void
    {
        $group = (clone $rows)->whereIn($column, $spellings);
        /** @var iterable<object{id: string, perfume_id: string, scope: string}> $matches */
        $matches = (clone $group)->orderByRaw("case when {$column} = ? then 0 else 1 end", [$preferred])
            ->orderBy('id')->get(['id', 'perfume_id', $scope.' as scope']);

        $seen = [];
        $duplicates = [];
        foreach ($matches as $row) {
            $key = $row->perfume_id.'|'.$row->scope;
            if (isset($seen[$key])) {
                $duplicates[] = $row->id;
            }
            $seen[$key] = true;
        }

        foreach (array_chunk($duplicates, 1000) as $ids) {
            (clone $rows)->whereIn('id', $ids)->delete();
        }

        $group->where($column, '<>', $preferred)->update([$column => $preferred, 'updated_at' => now()]);
    }
}
