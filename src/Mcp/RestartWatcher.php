<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Mcp;

use Mcp\Server\Transport\Stdio\RunnerControlInterface;
use Mcp\Server\Transport\Stdio\RunnerState;
use Windwalker\Filesystem\Path;

/**
 * Stops the stdio MCP server when a restart signal newer than its start time is found.
 */
class RestartWatcher implements RunnerControlInterface
{
    private int $lastCheck = 0;

    private bool $stopped = false;

    public function __construct(
        protected string $file,
        protected int $startedAt = 0,
        protected int $interval = 1,
    ) {
        $this->startedAt = $startedAt ?: time();
        $this->file = Path::normalize($file, '/');
    }

    public static function getDefaultFile(): string
    {
        return WINDWALKER_TEMP . '/mcp/restart';
    }

    public function getState(): RunnerState
    {
        if ($this->stopped) {
            return RunnerState::STOP;
        }

        $now = time();

        if ($now - $this->lastCheck < $this->interval) {
            return RunnerState::RUNNING;
        }

        $this->lastCheck = $now;

        if ($this->shouldRestart()) {
            $this->stopped = true;

            return RunnerState::STOP;
        }

        return RunnerState::RUNNING;
    }

    public function shouldRestart(): bool
    {
        clearstatcache(true, $this->file);

        if (!is_file($this->file)) {
            return false;
        }

        $time = (int) trim((string) @file_get_contents($this->file));

        return $time > $this->startedAt;
    }
}
