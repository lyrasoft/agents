<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Debugger;

use Windwalker\Debugger\Module\Dashboard\DashboardRepository;

/**
 * Dashboard repository that always reads debugger data, regardless of APP_ENV.
 */
class McpDashboardRepository extends DashboardRepository
{
    protected function isDevMode(): bool
    {
        return true;
    }
}
