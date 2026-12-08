<?php

declare(strict_types=1);

namespace Src\Businesses\Logo\Application\UseCases;

use Src\Businesses\Logo\Application\Contracts\BusinessLogos;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\FileStorage;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class RemoveBusinessLogo
{
    public function __construct(
        private BusinessLogos $logos,
        private FileStorage $storage,
        private BusinessContext $businessContext,
        private TransactionRunner $transaction,
    ) {}

    public function execute(): void
    {
        $business = $this->businessContext->current();

        $this->transaction->run(function () use ($business): void {
            $path = $this->logos->pathForUpdate($business);
            if ($path === null) {
                return;
            }

            $this->logos->save($business, null);
            $this->storage->deleteAfterCommit($path);
        });
    }
}
