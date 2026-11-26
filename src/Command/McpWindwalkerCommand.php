<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use InvalidArgumentException;
use Mcp\Server\Server;
use Mcp\Server\Transport\StdioTransport;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;

/**
 * @psalm-type SearchChunk = array{
 *     id: string,
 *     type: string,
 *     score: float,
 *     text: string,
 *     item: array{key: string, timestamp?: int, metadata?: array<string, mixed>},
 *     scoring_details?: array<string, mixed>,
 *     instance_id?: string,
 * }
 * @psalm-type SearchResponse = array{
 *     success: bool,
 *     result: array{query_kind?: string, search_query?: string, chunks: list<SearchChunk>},
 * }
 */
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

    /**
     * @param  string  $query   Search text.
     * @param  string  $format  URL format of results: "md" (default, Markdown pages) or "html".
     */
    public static function search(string $query, string $format = 'md'): string
    {
        if (!in_array($format, ['md', 'html'], true)) {
            throw new InvalidArgumentException('Format must be "md" or "html".');
        }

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

        return static::rewriteUrls($result, $format);
    }

    public static function rewriteUrls(string $json, string $format = 'md'): string
    {
        /** @var SearchResponse|mixed $data */
        $data = json_decode($json, true);

        if (!is_array($data) || !isset($data['result']['chunks']) || !is_array($data['result']['chunks'])) {
            return $json;
        }

        $ext = $format === 'html' ? 'html' : 'md';
        $from = $ext === 'html' ? 'md' : 'html';

        foreach ($data['result']['chunks'] as &$chunk) {
            if (isset($chunk['item']['key']) && is_string($chunk['item']['key'])) {
                $chunk['item']['key'] = preg_replace(
                    '/\.' . $from . '(?=$|[?#])/',
                    '.' . $ext,
                    $chunk['item']['key']
                );
            }
        }

        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
