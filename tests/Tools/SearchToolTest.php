<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests\Tools;

use InvalidArgumentException;
use Lyrasoft\Agents\Tools\ApplicationInfoTool;
use Lyrasoft\Agents\Tools\ChatTool;
use Lyrasoft\Agents\Tools\DatabaseConnectionsTool;
use Lyrasoft\Agents\Tools\DatabaseQueryTool;
use Lyrasoft\Agents\Tools\DatabaseSchemaTool;
use Lyrasoft\Agents\Tools\LastErrorTool;
use Lyrasoft\Agents\Tools\DebuggerDataTool;
use Lyrasoft\Agents\Tools\DebuggerHistoryTool;
use Lyrasoft\Agents\Tools\ReadLogsTool;
use Lyrasoft\Agents\Tools\SearchTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SearchToolTest extends TestCase
{
    protected function payload(string $key): string
    {
        return json_encode(['success' => true, 'result' => ['chunks' => [['item' => ['key' => $key]]]]]);
    }

    public function testRewriteToHtml(): void
    {
        $out = json_decode(SearchTool::rewriteUrls($this->payload('https://x/a.md#top'), 'html'), true);

        $this->assertSame('https://x/a.html#top', $out['result']['chunks'][0]['item']['key']);
    }

    public function testRewriteToMarkdown(): void
    {
        $out = json_decode(SearchTool::rewriteUrls($this->payload('https://x/a.html'), 'md'), true);

        $this->assertSame('https://x/a.md', $out['result']['chunks'][0]['item']['key']);
    }

    public function testNonSearchResponseIsReturnedAsIs(): void
    {
        $this->assertSame('not json', SearchTool::rewriteUrls('not json'));
        $this->assertSame('{"a":1}', SearchTool::rewriteUrls('{"a":1}'));
    }

    public function testInvalidFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SearchTool()->handle('x', 'pdf');
    }

    #[DataProvider('toolNames')]
    public function testToolNamesUseUnderscores(string $class, string $expected): void
    {
        $this->assertSame($expected, $class::NAME);
        $this->assertDoesNotMatchRegularExpression('/-/', $class::NAME);
    }

    public static function toolNames(): array
    {
        return [
            [SearchTool::class, 'doc_search'],
            [ChatTool::class, 'chat'],
            [ApplicationInfoTool::class, 'application_info'],
            [ReadLogsTool::class, 'read_logs'],
            [LastErrorTool::class, 'last_error'],
            [DatabaseConnectionsTool::class, 'database_connections'],
            [DatabaseQueryTool::class, 'database_query'],
            [DatabaseSchemaTool::class, 'database_schema'],
            [DebuggerHistoryTool::class, 'debugger_history'],
            [DebuggerDataTool::class, 'debugger_data'],
        ];
    }
}
