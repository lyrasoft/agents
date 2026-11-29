<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use Windwalker\DI\Attributes\Autowire;
use Lyrasoft\Agents\Debugger\McpDashboardRepository;

class DebuggerHistoryTool
{
    public const string NAME = 'debugger_history';

    public const string DESCRIPTION = 'List the request history recorded by the local Windwalker web debugger (profiler), '
        . 'newest first. Use the returned "id" with debugger_data to read a single record. '
        . 'Always reads local profiler data (dev mode is forced in MCP).';

    public function __construct(#[Autowire] protected McpDashboardRepository $repository) {}

    /**
     * @param  int          $limit   Max records to return (1-100).
     * @param  string|null  $method  Only this HTTP method, e.g. "POST".
     * @param  string|null  $url     Only records whose URL contains this text.
     * @param  int|null     $status  Only this response status code, e.g. 500.
     * @param  bool|null    $ajax    Only ajax (true) or non-ajax (false) requests. Omit for all.
     * @param  string|null  $since   Only records after this time, e.g. "-10 minutes".
     */
    public function handle(
        int $limit = 20,
        ?string $method = null,
        ?string $url = null,
        ?int $status = null,
        ?bool $ajax = null,
        ?string $since = null,
    ): string {
        $items = $this->repository->getItems(100, false);

        if ($items === []) {
            return 'No debugger history found. Make sure the web debugger is enabled and has recorded requests.';
        }

        $sinceTime = $since !== null && $since !== '' ? strtotime($since) : null;

        if ($since && $sinceTime === false) {
            throw new \InvalidArgumentException(sprintf('Invalid "since" time: %s', $since));
        }

        $result = [];

        foreach ($items as $item) {
            $item = (array) json_decode((string) json_encode($item), true);
            $time = (float) ($item['time'] ?? 0);
            $itemStatus = $item['response']['status'] ?? null;

            if ($method && strcasecmp((string) ($item['method'] ?? ''), $method) !== 0) {
                continue;
            }

            if ($url && !str_contains((string) ($item['url'] ?? ''), $url)) {
                continue;
            }

            if ($status !== null && $itemStatus !== $status) {
                continue;
            }

            if ($ajax !== null && (bool) ($item['ajax'] ?? false) !== $ajax) {
                continue;
            }

            if ($sinceTime && $time < $sinceTime) {
                continue;
            }

            $result[] = [
                'id' => $item['id'] ?? null,
                'time' => $time ? date('Y-m-d H:i:s', (int) $time) : null,
                'method' => $item['method'] ?? null,
                'url' => $item['url'] ?? null,
                'status' => $itemStatus,
                'ajax' => (bool) ($item['ajax'] ?? false),
                'ip' => $item['ip'] ?? null,
            ];

            if (count($result) >= max(1, min($limit, 100))) {
                break;
            }
        }

        if ($result === []) {
            return 'No debugger record matches the filters.';
        }

        return ReadLogsTool::encode($result);
    }
}
