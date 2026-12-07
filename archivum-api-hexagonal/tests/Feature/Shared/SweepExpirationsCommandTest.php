<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\PendingCommand;
use Src\Sales\Orders\Infrastructure\Jobs\ExpireUnpaidOrderJob;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class);

it('logs the skipped sweep once when the maintenance password is unset', function (): void {
    config(['database.connections.pgsql_maintenance.password' => '']);
    Log::shouldReceive('info')->once()->with('Expiration sweep skipped: no maintenance password is configured.', [
        'orders' => 0, 'packs' => 0, 'waitlist_offers' => 0, 'appointment_reminders' => 0,
    ]);

    $command = artisan('archivum:sweep-expirations');
    assert($command instanceof PendingCommand);
    $command->assertSuccessful()->run();
    expect(DB::table('jobs')->count())->toBe(0);
});

it('reads two stores using only SELECT and recovers lost expirations with tenant-scoped jobs', function (): void {
    config(['queue.default' => 'database']);
    travelTo('2026-12-07 09:00:00');

    // The separate maintenance connection needs committed fixtures. Clean them after the test transaction ends.
    inParallel(['businesses', 'users', 'jobs']);
    DB::setDefaultConnection('pgsql_locks');
    try {
        $first = StoredOrders::create(StaffedBusiness::create(), withBottle: false, withDecant: true);
        $second = StoredOrders::create(StaffedBusiness::create(), withBottle: false, withDecant: true);
        $future = StoredOrders::create(StaffedBusiness::create(), withBottle: false, withDecant: true);

        foreach ([$first, $second, $future] as $fixture) {
            $order = $fixture['order'];
            app(BusinessTransaction::class)->run($order->business_id, function () use ($order, $future): void {
                $order->update(['expires_at' => $order->id === $future['order']->id ? now()->addHour() : now()->addMinutes(30)]);
            });
        }

        ExpireUnpaidOrderJob::dispatch($first['order']->id, $first['order']->business_id)->delay(now()->addMinutes(30));
        ExpireUnpaidOrderJob::dispatch($second['order']->id, $second['order']->business_id)->delay(now()->addMinutes(30));
        expect(DB::table('jobs')->count())->toBe(2);
        DB::table('jobs')->where('id', DB::table('jobs')->min('id'))->delete();
    } finally {
        DB::setDefaultConnection('pgsql');
    }

    $maintenance = DB::connection('pgsql_maintenance');
    expect($maintenance->scalar('select current_user'))->toBe('archivum_maintenance')
        ->and($maintenance->table('orders')->whereIn('id', [$first['order']->id, $second['order']->id])->distinct()->count('business_id'))->toBe(2)
        ->and((array) $maintenance->selectOne('select rolbypassrls, rolsuper, rolcreatedb, rolcreaterole from pg_roles where rolname = current_user'))
        ->toBe(['rolbypassrls' => true, 'rolsuper' => false, 'rolcreatedb' => false, 'rolcreaterole' => false]);
    expect($maintenance->scalar('select count(*) from pg_tables where tableowner = current_user'))->toBe(0);
    expect($maintenance->table('pg_tables')->where('schemaname', 'public')
        ->whereRaw("has_table_privilege(current_user, format('%I.%I', schemaname, tablename), 'SELECT')")
        ->orderBy('tablename')->pluck('tablename')->all())
        ->toBe(['appointment_reminders', 'appointments', 'decant_packs', 'orders', 'payments', 'refunds', 'waitlist_entries']);

    foreach ([
        'insert into orders (id) values (uuidv7())',
        'update orders set status = status',
        'delete from orders',
        'select id from users',
        'select id from customers',
    ] as $statement) {
        expect(fn () => $maintenance->statement($statement))->toThrow(QueryException::class, 'Insufficient privilege');
    }

    travelTo('2026-12-07 09:30:00');
    $log = Log::spy();
    $command = artisan('archivum:sweep-expirations');
    assert($command instanceof PendingCommand);
    $command->assertSuccessful()->run();
    $log->shouldHaveReceived('info')->once()->with('Expiration sweep dispatch totals.', [
        'orders' => 2, 'packs' => 0, 'waitlist_offers' => 0, 'appointment_reminders' => 0,
    ]);
    expect(DB::table('jobs')->count())->toBe(3);

    for ($job = 0; $job < 3; $job++) {
        $worker = artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0]);
        assert($worker instanceof PendingCommand);
        $worker->assertSuccessful()->run();

        if ($job === 0) {
            expect($maintenance->table('orders')->where('id', $first['order']->id)->value('status'))->toBe('pending_payment');
        }
    }

    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);
    foreach ([$first, $second, $future] as $fixture) {
        $order = $fixture['order'];
        $bottle = $fixture['bottle'];
        assert($bottle !== null);
        $expired = $order->id !== $future['order']->id;

        app(BusinessTransaction::class)->run($order->business_id, function () use ($order, $bottle, $expired): void {
            expect(DB::table('orders')->where('id', $order->id)->value('status'))->toBe($expired ? 'expired' : 'pending_payment')
                ->and(DB::table('decant_bottles')->where('id', $bottle->id)->value('reserved_ml'))->toBe($expired ? 0 : 5)
                ->and(DB::table('decant_movements')->where('decant_bottle_id', $bottle->id)->where('type', 'release')->count())->toBe($expired ? 1 : 0);
        });
    }
})->skip(fn (): bool => ! DB::table('pg_roles')->where('rolname', 'archivum_maintenance')->exists(), 'This database has no maintenance role.');
