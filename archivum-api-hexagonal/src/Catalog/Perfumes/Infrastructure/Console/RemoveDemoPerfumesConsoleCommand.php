<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Infrastructure\Console;

use Database\Seeders\CatalogDemoSeeder;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Src\Shared\Infrastructure\Cache\CatalogVersion;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('archivum:quitar-perfumes-de-prueba {--dry-run : Muestra los cambios previstos sin guardarlos}')]
final class RemoveDemoPerfumesConsoleCommand extends Command
{
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('catalog.remove_demo_perfumes_description'));
    }

    /**
     * Find the fictitious perfumes of the demo seeder in every store. One that nothing uses goes away with its
     * presentations, notes, tags, supplier prices and fictitious bottles; one that an order, an appointment, a purchase
     * order or a decant movement uses is deactivated with its presentations, so the history stays and the showcase
     * stops showing it.
     */
    public function handle(BusinessTransaction $transaction): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->info(__('catalog.remove_demo_perfumes_dry_run'));
        }

        $deleted = 0;
        $deactivated = 0;
        foreach (DB::table('businesses')->orderBy('id')->pluck('id') as $id) {
            $businessId = (string) $id;
            [$gone, $hidden] = $transaction->run($businessId, fn (): array => $this->removeFrom($businessId, $dryRun));
            $deleted += $gone;
            $deactivated += $hidden;
        }

        if ($deleted + $deactivated === 0) {
            $this->info(__('catalog.remove_demo_perfumes_none'));

            return self::SUCCESS;
        }

        $this->info(__($dryRun ? 'catalog.remove_demo_perfumes_planned' : 'catalog.remove_demo_perfumes_summary', [
            'deleted' => $deleted, 'deactivated' => $deactivated,
        ]));

        return self::SUCCESS;
    }

    /** @return array{int, int} The perfumes deleted and deactivated in the store of the open transaction. */
    private function removeFrom(string $businessId, bool $dryRun): array
    {
        $deleted = 0;
        $deactivated = 0;

        // Lock them first, so a panel edit or an order waits for this transaction.
        /** @var iterable<object{id: string, brand: string, name: string, concentration: string, is_active: bool}> $perfumes */
        $perfumes = $this->demoPerfumes($businessId)->orderBy('id')->lockForUpdate()->get(['id', 'brand', 'name', 'concentration', 'is_active']);

        foreach ($perfumes as $perfume) {
            $variantIds = DB::table('perfume_variants')->where('perfume_id', $perfume->id)->pluck('id')->all();
            $bottleIds = DB::table('decant_bottles')->whereIn('perfume_variant_id', $variantIds)->pluck('id')->all();
            $label = OutputFormatter::escape("{$perfume->brand} {$perfume->name} {$perfume->concentration}");

            if ($this->isUsed($perfume->id, $variantIds, $bottleIds)) {
                $variants = DB::table('perfume_variants')->whereIn('id', $variantIds);
                if (! $perfume->is_active && ! (clone $variants)->where('is_active', true)->exists()) {
                    continue;
                }

                $this->line(__('catalog.remove_demo_perfumes_deactivated', ['business' => $businessId, 'perfume' => $label]));
                $deactivated++;

                if (! $dryRun) {
                    $variants->update(['is_active' => false, 'updated_at' => now()]);
                    DB::table('perfumes')->where('id', $perfume->id)->update(['is_active' => false, 'updated_at' => now()]);
                }

                continue;
            }

            $this->line(__('catalog.remove_demo_perfumes_deleted', ['business' => $businessId, 'perfume' => $label]));
            $deleted++;

            if (! $dryRun) {
                DB::table('supplier_prices')->whereIn('perfume_variant_id', $variantIds)->delete();
                DB::table('decant_bottles')->whereIn('id', $bottleIds)->delete();
                // The notes, tags and presentations go with the perfume through their foreign keys.
                DB::table('perfumes')->where('id', $perfume->id)->delete();
            }
        }

        if (! $dryRun && $deleted + $deactivated > 0) {
            CatalogVersion::changed($businessId);
        }

        return [$deleted, $deactivated];
    }

    /** The perfumes of the store whose brand, name and concentration match a fictitious perfume of the demo seeder. */
    private function demoPerfumes(string $businessId): Builder
    {
        return DB::table('perfumes')->where('business_id', $businessId)
            ->where(function (Builder $query): void {
                foreach (CatalogDemoSeeder::fictitiousPerfumes() as [$brand, $name, $concentration]) {
                    $query->orWhere(fn (Builder $perfume): Builder => $perfume
                        ->where('brand', $brand)->where('name', $name)->where('concentration', $concentration));
                }
            });
    }

    /**
     * Whether an order, an appointment, a purchase order or a decant movement points to the perfume. Movements are
     * insert-only for the application role, so a bottle with movements is never deleted.
     *
     * @param  array<array-key, mixed>  $variantIds
     * @param  array<array-key, mixed>  $bottleIds
     */
    private function isUsed(string $perfumeId, array $variantIds, array $bottleIds): bool
    {
        return DB::table('appointment_perfumes')->where('perfume_id', $perfumeId)->exists()
            || DB::table('order_lines')->where(fn (Builder $line): Builder => $line
                ->whereIn('perfume_variant_id', $variantIds)->orWhereIn('decant_bottle_id', $bottleIds))->exists()
            || DB::table('purchase_order_lines')->whereIn('perfume_variant_id', $variantIds)->exists()
            || DB::table('decant_movements')->whereIn('decant_bottle_id', $bottleIds)->exists();
    }
}
