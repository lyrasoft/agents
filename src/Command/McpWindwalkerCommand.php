<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Mcp\Server\Server;
use Mcp\Server\Transport\StdioTransport;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;

#[CommandWrapper(description: 'Run a stdio MCP server that searches the Windwalker docs.')]
class McpWindwalkerCommand implements CommandInterface
{
    public const string SEARCH_URL = 'https://docs-search.windwalker.io/search';

    public function configure(Command $command): void
    {
        //
    }

    public function execute(IOInterface $io): int
    {
        return Server::builder()
            ->setServerInfo('windwalker-docs', '1.0.0')
            ->addTool(
                static::search(...),
                name: 'windwalker_docs_search',
                description: 'Search the official Windwalker framework documentation.',
            )
            ->build()
            ->run(new StdioTransport());
    }

    public static function search(string $query): string
    {
        $context = stream_context_create(
            [
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => json_encode(['messages' => [['role' => 'user', 'content' => $query]]]),
                    'timeout' => 30,
                ],
            ]
        );

        $result = @file_get_contents(static::SEARCH_URL, false, $context);

        if ($result === false) {
            throw new RuntimeException('Unable to reach the Windwalker docs search API.');
        }

        return $result;
    }
}
