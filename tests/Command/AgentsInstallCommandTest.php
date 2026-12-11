<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests\Command;

use Lyrasoft\Agents\Command\AgentsInstallCommand;
use Lyrasoft\Agents\Task\DownloadTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use ReflectionMethod;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Task\TaskRunner;

class AgentsInstallCommandTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agents-install-' . uniqid();
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->root);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }

        rmdir($dir);
    }

    private function createCommand(): AgentsInstallCommand
    {
        return new AgentsInstallCommand(
            $this->createStub(ApplicationInterface::class),
            $this->createStub(TaskRunner::class),
        );
    }

    private function call(string $method, mixed ...$args): mixed
    {
        return new ReflectionMethod(AgentsInstallCommand::class, $method)
            ->invoke($this->createCommand(), ...$args);
    }

    #[DataProvider('unsafePathProvider')]
    public function testHasUnsafePathSegments(string $path, bool $expected): void
    {
        self::assertSame($expected, $this->call('hasUnsafePathSegments', $path));
    }

    public static function unsafePathProvider(): array
    {
        return [
            ['.agents', false],
            ['a/b/c.md', false],
            ['..', true],
            ['a/../b', true],
            ['/abs', true],
            ['a\\b', true],
            ['a/..b', false],
        ];
    }

    public function testMatchPaths(): void
    {
        self::assertTrue($this->call('matchPaths', 'skills/a.md', []));
        self::assertTrue($this->call('matchPaths', 'skills/a.md', ['skills']));
        self::assertTrue($this->call('matchPaths', 'skills', ['skills']));
        self::assertFalse($this->call('matchPaths', 'skillset/a.md', ['skills']));
        self::assertFalse($this->call('matchPaths', 'docs/a.md', ['skills']));
    }

    #[DataProvider('rateLimitProvider')]
    public function testIsRateLimited(int $status, string $remaining, string $body, bool $expected): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('getHeaderLine')->willReturn($remaining);
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willReturn($body);
        $response->method('getBody')->willReturn($stream);

        self::assertSame($expected, $this->call('isRateLimited', $response));
    }

    public static function rateLimitProvider(): array
    {
        return [
            'too many requests' => [429, '', '', true],
            'forbidden with zero remaining' => [403, '0', '{}', true],
            'forbidden with message' => [403, '5', '{"message":"API rate limit exceeded"}', true],
            'plain forbidden' => [403, '5', '{"message":"Forbidden"}', false],
            'not found' => [404, '0', '', false],
        ];
    }

    public function testLinkAgentsInstructionsCreatesFile(): void
    {
        $io = $this->createMock(IOInterface::class);
        $io->expects($this->once())->method('writeln');

        $this->call('linkAgentsInstructions', $io, $this->root, '.agents');

        self::assertSame("@.agents/main.instructions.md\n", file_get_contents($this->root . '/AGENTS.md'));
    }

    public function testLinkAgentsInstructionsKeepsExistingFile(): void
    {
        file_put_contents($this->root . '/AGENTS.md', 'custom');

        $io = $this->createMock(IOInterface::class);
        $io->expects($this->never())->method('writeln');

        $this->call('linkAgentsInstructions', $io, $this->root, '.agents');

        self::assertSame('custom', file_get_contents($this->root . '/AGENTS.md'));
    }

    public function testLinkReviewInstructionsCreatesFile(): void
    {
        $io = $this->createMock(IOInterface::class);
        $io->expects($this->once())->method('writeln');

        $this->call('linkReviewInstructions', $io, $this->root, '.agents');

        self::assertSame("@.agents/instructions/review.instructions.md\n", file_get_contents($this->root . '/REVIEW.md'));
    }

    public function testLinkReviewInstructionsKeepsExistingFile(): void
    {
        file_put_contents($this->root . '/REVIEW.md', 'custom');

        $io = $this->createMock(IOInterface::class);
        $io->expects($this->never())->method('writeln');

        $this->call('linkReviewInstructions', $io, $this->root, '.agents');

        self::assertSame('custom', file_get_contents($this->root . '/REVIEW.md'));
    }

    public function testLinkCopilotInstructionsCreatesDirAndFile(): void
    {
        $io = $this->createStub(IOInterface::class);

        $this->call('linkCopilotInstructions', $io, $this->root, '.agents');

        self::assertSame(
            "@../.agents/main.instructions.md\n",
            file_get_contents($this->root . '/.github/copilot-instructions.md')
        );
    }

    public function testLinkCopilotInstructionsAppendsOnceOnly(): void
    {
        mkdir($this->root . '/.github');
        $file = $this->root . '/.github/copilot-instructions.md';
        file_put_contents($file, "# Existing\n");

        $io = $this->createStub(IOInterface::class);

        $this->call('linkCopilotInstructions', $io, $this->root, '.agents');
        $this->call('linkCopilotInstructions', $io, $this->root, '.agents');

        self::assertSame("# Existing\n\n@../.agents/main.instructions.md\n", file_get_contents($file));
    }

    public function testTokenCacheRoundTrip(): void
    {
        $oldHome = getenv('HOME');
        $oldProfile = getenv('USERPROFILE');
        putenv('HOME=' . $this->root);
        putenv('USERPROFILE=' . $this->root);

        try {
            self::assertNull($this->call('readCachedToken'));

            $this->call('cacheToken', 'ghp_test');

            self::assertSame('ghp_test', $this->call('readCachedToken'));
            self::assertFileExists($this->root . '/.lyra/.github.token');

            $this->call('clearCachedToken');

            self::assertNull($this->call('readCachedToken'));
            self::assertFileDoesNotExist($this->root . '/.lyra/.github.token');
        } finally {
            putenv($oldHome === false ? 'HOME' : 'HOME=' . $oldHome);
            putenv($oldProfile === false ? 'USERPROFILE' : 'USERPROFILE=' . $oldProfile);
        }
    }

    public function testDownloadTaskGhApiReturnsNullWhenBinaryMissing(): void
    {
        self::assertNull(DownloadTask::ghApi($this->root . '/no-such-gh', 'repos/a/b'));
    }

    public function testDownloadTaskIgnoresGhWithoutValidSha(): void
    {
        $task = new DownloadTask(
            repo: 'a/b',
            ref: 'main',
            token: null,
            files: ['files/x.md' => $this->root . '/x.md'],
            gh: $this->root . '/no-such-gh',
            shas: ['files/x.md' => 'not-a-sha'],
        );

        $method = new ReflectionMethod($task, 'downloadByGh');

        self::assertNull($method->invoke($task, 'files/x.md'));
        self::assertNull($method->invoke($task, 'files/missing.md'));
    }
}
