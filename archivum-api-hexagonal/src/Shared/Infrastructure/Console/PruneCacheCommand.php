<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Console;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Delete the expired rows of the cache. The database store only deletes the ones somebody asks for again, and nobody asks
 * for the answers of an old version of a showcase (#188).
 */
#[Signature('archivum:prune-cache')]
final class PruneCacheCommand extends Command
{
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('maintenance.prune_cache'));
    }

    public function handle(): int
    {
        $store = Cache::getStore();

        if ($store instanceof DatabaseStore) {
            $store->getConnection()->table(config()->string('cache.stores.database.table'))
                ->where('expiration', '<=', now()->getTimestamp())->delete();
        }

        return self::SUCCESS;
    }
}
