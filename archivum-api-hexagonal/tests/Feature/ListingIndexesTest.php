<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\RefreshDatabaseAsOwner;

pest()->use(RefreshDatabaseAsOwner::class);

it('keeps the listing indexes documented in docs/database.md', function (): void {
    expect(DB::scalar('select current_user'))->toBe('archivum_app');

    $indexes = DB::table('pg_catalog.pg_indexes')
        ->where('schemaname', 'public')
        ->get(['tablename', 'indexname', 'indexdef'])
        ->groupBy('tablename');

    $expected = [
        'perfumes' => ['business_id, is_active', 'business_id, is_active, lower((family)::text)'],
        'perfume_notes' => ['business_id, perfume_id, layer, note'],
        'perfume_tags' => ['business_id, perfume_id, kind, value'],
        'perfume_variants' => ['business_id, perfume_id, size_ml', 'business_id, is_active'],
        'services' => ['business_id, is_active'],
        'business_hours' => ['business_id, weekday'],
        'members' => ['business_id, attends_appointments'],
        'staff_schedules' => ['business_id, member_id, weekday'],
        'schedule_blocks' => ['business_id, starts_at, ends_at', 'business_id, member_id, starts_at'],
        'appointments' => ['business_id, starts_at', 'business_id, member_id, starts_at', 'business_id, customer_id, starts_at'],
        'appointment_perfumes' => ['business_id, appointment_id, perfume_id'],
        'decant_bottles' => ['business_id, opened_at, id', 'business_id, perfume_variant_id, status'],
        'orders' => ['business_id, created_at DESC, id DESC', 'business_id, customer_id, created_at', 'business_id, status, expires_at'],
        'order_lines' => ['business_id, order_id'],
    ];

    foreach ($expected as $table => $definitions) {
        $tableIndexes = $indexes->get($table, collect());

        foreach ($definitions as $columns) {
            expect($tableIndexes->contains(
                fn (stdClass $index): bool => str_ends_with((string) $index->indexdef, " USING btree ({$columns})"),
            ))->toBeTrue("Missing btree index on {$table} ({$columns}).");
        }
    }

    $exclusion = $indexes->get('appointments', collect())->firstWhere('indexname', 'appointments_member_slot_exclusion');
    expect((string) ($exclusion->indexdef ?? ''))
        ->toContain('USING gist (business_id, member_id, tstzrange(starts_at, blocked_until)) WHERE', "'held'", "'confirmed'");
});
