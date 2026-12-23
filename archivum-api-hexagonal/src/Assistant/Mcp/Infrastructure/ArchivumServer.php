<?php

declare(strict_types=1);

namespace Src\Assistant\Mcp\Infrastructure;

use Laravel\Mcp\Server;
use Src\Catalog\Showcase\Infrastructure\Mcp\SearchPerfumesTool;
use Src\Scheduling\Appointments\Infrastructure\Mcp\AppointmentsOfTheDayTool;
use Src\Scheduling\Availability\Infrastructure\Mcp\CheckAvailabilityTool;

/**
 * The MCP server an AI assistant of the store connects to. It only reads: its route runs every call in a READ ONLY
 * transaction pinned to the store of the token (#187).
 */
class ArchivumServer extends Server
{
    /** The only ability of a token of the assistant; no account carries it. */
    public const string ABILITY = 'mcp:read';

    protected string $name = 'ArchivumParfums';

    protected string $version = '1.0.0';

    protected string $instructions = 'Consulta los datos de una sola perfumería, la del token. Todas las herramientas son de solo lectura.';

    protected array $tools = [CheckAvailabilityTool::class, AppointmentsOfTheDayTool::class, SearchPerfumesTool::class];
}
