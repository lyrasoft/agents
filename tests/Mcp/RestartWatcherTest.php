<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests\Mcp;

use Lyrasoft\Agents\Mcp\RestartWatcher;
use Mcp\Server\Transport\Stdio\RunnerState;
use PHPUnit\Framework\TestCase;

class RestartWatcherTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/mcp-restart-' . uniqid() . '/restart';
        mkdir(dirname($this->file), 0777, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        @rmdir(dirname($this->file));
    }

    public function testRunningWithoutFile(): void
    {
        $watcher = new RestartWatcher($this->file, 1000, 0);

        self::assertSame(RunnerState::RUNNING, $watcher->getState());
    }

    public function testStaleSignalIsIgnored(): void
    {
        file_put_contents($this->file, '999');

        $watcher = new RestartWatcher($this->file, 1000, 0);

        self::assertSame(RunnerState::RUNNING, $watcher->getState());
    }

    public function testNewSignalStops(): void
    {
        $watcher = new RestartWatcher($this->file, 1000, 0);
        self::assertSame(RunnerState::RUNNING, $watcher->getState());

        file_put_contents($this->file, '1001');

        self::assertSame(RunnerState::STOP, $watcher->getState());
        self::assertSame(RunnerState::STOP, $watcher->getState());
    }
}
