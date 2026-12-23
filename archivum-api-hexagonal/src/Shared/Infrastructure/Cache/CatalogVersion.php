<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Cache;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The version of what each store shows in its showcase. It is part of the key of every cached answer, so a change of
 * version leaves all the answers of that store behind at once, and no other store notices.
 */
final class CatalogVersion
{
    /** Read the version of a store; a store that has changed nothing since the cache was emptied has the first one. */
    public static function of(string $businessId): string
    {
        $version = Cache::get(self::key($businessId));

        return is_string($version) ? $version : 'first';
    }

    /**
     * Change the version once the open transaction commits: before that, a visitor would store the old catalog under the
     * new version. Every adapter that writes a perfume, a presentation, a bottle or the settings of a store calls it.
     * The write already happened, so a cache that fails only leaves the old answers until they expire.
     */
    public static function changed(string $businessId): void
    {
        DB::afterCommit(function () use ($businessId): void {
            try {
                // Its own transaction, so a failure of the database store never breaks one that is still open.
                DB::transaction(fn (): bool => Cache::forever(self::key($businessId), Str::random(16)));
            } catch (Throwable $exception) {
                Log::warning('The showcase cache could not be invalidated.', ['exception' => $exception::class]);
            }
        });
    }

    private static function key(string $businessId): string
    {
        return "catalog-version:{$businessId}";
    }
}
