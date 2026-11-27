<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Event;

use Mcp\Server\Builder;
use Windwalker\Event\BaseEvent;

/**
 * Fired before the Windwalker MCP server is built.
 *
 * Listeners can register extra tools: `$event->builder->addTool(...)`.
 */
class BuildMcpServerEvent extends BaseEvent
{
    public function __construct(public readonly Builder $builder) {}
}
