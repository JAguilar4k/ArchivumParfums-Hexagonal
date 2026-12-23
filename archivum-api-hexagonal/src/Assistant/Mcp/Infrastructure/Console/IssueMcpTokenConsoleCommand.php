<?php

declare(strict_types=1);

namespace Src\Assistant\Mcp\Infrastructure\Console;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Src\Assistant\Mcp\Infrastructure\ArchivumServer;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;

/** Give a store the token its AI assistant connects with, or revoke all of them. */
#[Signature('archivum:mcp-token {tienda} {--revoke}')]
final class IssueMcpTokenConsoleCommand extends Command
{
    /** Describe the command in Spanish for the command list. */
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('assistant.token_description'));
    }

    /** Issue or revoke, answering 1 when the store does not exist or the days are not valid. */
    public function handle(): int
    {
        $business = BusinessModel::query()->where('slug', $this->argument('tienda'))->first();

        if ($business === null) {
            $this->components->error(__('businesses.business_not_found'));

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $this->components->info(__('assistant.tokens_revoked', ['name' => $business->name, 'count' => $business->tokens()->delete()]));

            return self::SUCCESS;
        }

        $days = config()->integer('archivum.mcp.token_days');

        if ($days < 1) {
            $this->components->error(__('assistant.token_days_invalid'));

            return self::FAILURE;
        }

        $expiresAt = now()->addDays($days);
        $token = $business->createToken('Asistente de IA', [ArchivumServer::ABILITY], $expiresAt);

        $this->components->info(__('assistant.token_issued', ['name' => $business->name, 'date' => $expiresAt->format('d/m/Y H:i')]));
        // Alone on its line and without styles, so it can be copied whole. Only its hash is stored.
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
