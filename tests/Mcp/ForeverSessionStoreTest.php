<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests\Mcp;

use Lyrasoft\Agents\Mcp\ForeverSessionStore;
use Mcp\Server\Server;
use Mcp\Server\Transport\Stdio\RunnerControlInterface;
use Mcp\Server\Transport\Stdio\RunnerState;
use Mcp\Server\Transport\StdioTransport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

class ForeverSessionStoreTest extends TestCase
{
    public function testSessionPersistsUntilDestroyed(): void
    {
        $store = new ForeverSessionStore();
        $first = Uuid::v4();
        $second = Uuid::v4();

        self::assertFalse($store->exists($first));
        self::assertFalse($store->read($first));
        self::assertTrue($store->write($first, 'first'));
        self::assertTrue($store->write($second, 'second'));
        self::assertSame([], $store->gc());
        self::assertTrue($store->exists($first));
        self::assertSame('first', $store->read($first));

        self::assertTrue($store->write($first, 'updated'));
        self::assertSame('updated', $store->read($first));
        self::assertTrue($store->destroy($first));
        self::assertFalse($store->exists($first));
        self::assertFalse($store->read($first));
        self::assertSame('second', $store->read($second));
        self::assertTrue($store->destroy($first));
    }

    public function testStdioSessionSurvivesGarbageCollectionBetweenRequests(): void
    {
        $store = new ForeverSessionStore();
        $control = new class ($store) implements RunnerControlInterface {
            private int $ticks = 0;

            public function __construct(private readonly ForeverSessionStore $store) {}

            public function getState(): RunnerState
            {
                if (++$this->ticks === 2) {
                    $this->store->gc();
                }

                return RunnerState::RUNNING;
            }
        };
        $input = fopen('php://temp', 'r+b');
        $output = fopen('php://temp', 'r+b');

        try {
            fwrite($input, json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => '2025-03-26',
                    'capabilities' => new \stdClass(),
                    'clientInfo' => ['name' => 'test', 'version' => '1'],
                ],
            ], JSON_THROW_ON_ERROR) . "\n");
            fwrite($input, "{\"jsonrpc\":\"2.0\",\"id\":2,\"method\":\"ping\"}\n");
            rewind($input);

            $transport = new class ($input, $output, runnerControl: $control) extends StdioTransport {
                public function close(): void {}
            };

            Server::builder()->setSession($store)->build()->run($transport);

            rewind($output);
            $initialize = json_decode((string) fgets($output), true, flags: JSON_THROW_ON_ERROR);
            $ping = json_decode((string) fgets($output), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame(1, $initialize['id']);
            self::assertArrayHasKey('result', $initialize);
            self::assertSame(2, $ping['id']);
            self::assertArrayHasKey('result', $ping);
        } finally {
            fclose($input);
            fclose($output);
        }
    }
}
