<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Console;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Src\Payments\Payments\Application\UseCases\RefreshExchangeRate;

#[Signature('archivum:refresh-exchange-rate')]
final class RefreshExchangeRateConsoleCommand extends Command
{
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('payments.refresh_exchange_rate_description'));
    }

    public function handle(RefreshExchangeRate $refresh): int
    {
        if ($refresh->execute(now()->toDateTimeImmutable())) {
            return self::SUCCESS;
        }

        $this->warn(__('payments.exchange_rate_not_refreshed'));

        return self::FAILURE;
    }
}
