<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests\Log;

use InvalidArgumentException;
use Lyrasoft\Agents\Log\LogReader;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Application\ApplicationInterface;

class LogReaderTest extends TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/agents-logs-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/system', 0777, true);

        file_put_contents(
            $this->dir . '/system/error-2026-11-27.log',
            <<<LOG
            [2026-11-27T10:00:00.000000+08:00] app.ERROR: Boom happened {"code":1} []
            #0 stack line
            #1 another line
            [2026-11-27T11:00:00.000000+08:00] app.INFO: All good [] []

            LOG
        );
        file_put_contents(
            $this->dir . '/system/error-2026-11-26.log',
            "[2026-11-26T09:00:00.000000+08:00] app.WARNING: Old warning [] []\n"
        );
        file_put_contents(
            $this->dir . '/other-2026-11-27.log',
            "[2026-11-27T12:00:00.000000+08:00] app.CRITICAL: Other failure [] []\n"
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,system/}*.log', GLOB_BRACE) as $file) {
            unlink($file);
        }

        rmdir($this->dir . '/system');
        rmdir($this->dir);
    }

    protected function reader(?string $dir = null): LogReader
    {
        $app = $this->createStub(ApplicationInterface::class);
        $app->method('path')->willReturn($dir ?? $this->dir);

        return new LogReader($app);
    }

    public function testListChannels(): void
    {
        $channels = $this->reader()->listChannels();

        $this->assertSame(['other', 'system/error'], array_keys($channels));
        $this->assertSame(2, $channels['system/error']['files']);
        $this->assertSame('2026-11-26', $channels['system/error']['from']);
        $this->assertSame('2026-11-27', $channels['system/error']['to']);
    }

    public function testMissingDirectory(): void
    {
        $this->assertSame([], $this->reader($this->dir . '/nope')->listChannels());
    }

    public function testQueryNewestFirstAndMultilineMessage(): void
    {
        $entries = $this->reader()->query(channel: 'system/error');

        $this->assertCount(3, $entries);
        $this->assertSame('INFO', $entries[0]['level']);
        $this->assertSame('ERROR', $entries[1]['level']);
        $this->assertStringContainsString('#1 another line', $entries[1]['message']);
        $this->assertSame('WARNING', $entries[2]['level']);
    }

    public function testQueryOldestFirstAndLimit(): void
    {
        $entries = $this->reader()->query(channel: 'system/error', limit: 1, newestFirst: false);

        $this->assertCount(1, $entries);
        $this->assertSame('WARNING', $entries[0]['level']);
    }

    public function testChannelPrefixMatch(): void
    {
        $this->assertCount(3, $this->reader()->query(channel: 'system/'));
        $this->assertCount(3, $this->reader()->query(channel: 'system*'));
        $this->assertCount(1, $this->reader()->query(channel: 'other'));
    }

    public function testLevelFilters(): void
    {
        $reader = $this->reader();

        $this->assertCount(1, $reader->query(levels: ['error']));
        $this->assertCount(2, $reader->query(minLevel: 'error'));
        $this->assertCount(1, $reader->query(levels: ['warn']));
    }

    public function testKeywordAndRegex(): void
    {
        $reader = $this->reader();

        $this->assertCount(1, $reader->query(keyword: 'boom'));
        $this->assertCount(1, $reader->query(regex: 'other\s+failure'));
        $this->assertCount(0, $reader->query(keyword: 'nothing-here'));
    }

    public function testTimeRange(): void
    {
        $entries = $this->reader()->query(from: '2026-11-27T10:30:00+08:00', to: '2026-11-27T11:30:00+08:00');

        $this->assertCount(1, $entries);
        $this->assertSame('INFO', $entries[0]['level']);
    }

    public function testInvalidInputs(): void
    {
        $reader = $this->reader();

        $this->expectException(InvalidArgumentException::class);
        $reader->query(levels: ['nope']);
    }

    public function testInvalidRegex(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->reader()->query(regex: '(unclosed');
    }

    public function testNormalizeLevel(): void
    {
        $this->assertSame('WARNING', $this->reader()->normalizeLevel(' warn '));
    }
}
