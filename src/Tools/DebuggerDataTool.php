<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use Windwalker\DI\Attributes\Autowire;
use Lyrasoft\Agents\Debugger\McpDashboardRepository;

class DebuggerDataTool
{
    public const string NAME = 'debugger_data';

    public const string DESCRIPTION = 'Read one record of the local Windwalker web debugger (profiler). '
        . 'Sections: basic, db (SQL queries), routing, http (request/response), profiler (timeline), '
        . 'events, system (config, large: prefer "path"). Defaults to the latest record. '
        . 'Always reads local profiler data (dev mode is forced in MCP).';

    public const array SECTIONS = ['basic', 'db', 'routing', 'http', 'profiler', 'events', 'system'];

    public function __construct(#[Autowire] protected McpDashboardRepository $repository) {}

    /**
     * @param  string|null  $id                Record ID from debugger_history. Omit for the latest record.
     * @param  string       $section           One of: basic, db, routing, http, profiler, events, system.
     * @param  string|null  $path              Dot path inside the section, e.g. "response.status" (http).
     * @param  string|null  $keyword           db: only queries containing this text. profiler: only items whose label contains it.
     * @param  float|null   $minTime           db: only queries slower than this many milliseconds. profiler: only items with duration (ms) >= this.
     * @param  string|null  $connection        db: only this connection name.
     * @param  bool         $includeBacktrace  db: include the backtrace of each query.
     * @param  int          $limit             Max items for db queries / profiler items (0 for unlimited).
     * @param  int          $maxLength         Truncate the output to this many characters, 0 for no truncation.
     * @param  string|null  $sort              Set "time" to sort db queries / profiler items slowest first (applied before limit).
     */
    public function handle(
        ?string $id = null,
        string $section = 'basic',
        ?string $path = null,
        ?string $keyword = null,
        ?float $minTime = null,
        ?string $connection = null,
        bool $includeBacktrace = false,
        int $limit = 50,
        int $maxLength = 20000,
        ?string $sort = null,
    ): string {
        if (!in_array($section, static::SECTIONS, true)) {
            throw new \InvalidArgumentException('Section must be one of: ' . implode(', ', static::SECTIONS));
        }

        if (!$id) {
            $items = $this->repository->getItems(1, false);
            $last = (array) json_decode((string) json_encode(array_shift($items)), true);
            $id = $last['id'] ?? null;

            if (!$id) {
                return 'No debugger history found. Make sure the web debugger is enabled and has recorded requests.';
            }
        }

        $data = $this->repository->getDataByPath($id, $section . ($path ? '::' . $path : ''));
        $data = json_decode((string) json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE), true);

        if (!$path) {
            if ($section === 'db' && is_array($data)) {
                $data = $this->filterDb($data, $keyword, $minTime, $connection, $includeBacktrace, $limit, $sort === 'time');
            } elseif ($section === 'profiler' && is_array($data)) {
                $data = $this->filterProfiler($data, $keyword, $minTime, $limit, $sort === 'time');
            }
        }

        $output = ReadLogsTool::encode(['id' => $id, 'section' => $section, 'path' => $path, 'data' => $data]);

        if ($maxLength > 0 && mb_strlen($output) > $maxLength) {
            $output = mb_substr($output, 0, $maxLength)
                . "\n... truncated, narrow it with \"path\" / filters or raise maxLength.";
        }

        return $output;
    }

    protected function filterDb(
        array $data,
        ?string $keyword,
        ?float $minTime,
        ?string $connection,
        bool $backtrace,
        int $limit,
        bool $sortByTime = false,
    ): array {
        $queries = [];
        $total = 0;

        foreach ((array) ($data['queries'] ?? []) as $conn => $list) {
            if ($connection && $conn !== $connection) {
                continue;
            }

            foreach ((array) $list as $query) {
                $total++;
                $sql = (string) ($query['debug_query'] ?? $query['raw_query'] ?? '');
                $ms = (float) ($query['time'] ?? 0) * 1000;

                if ($keyword && stripos($sql, $keyword) === false) {
                    continue;
                }

                if ($minTime !== null && $ms < $minTime) {
                    continue;
                }

                $row = [
                    'connection' => $conn,
                    'sql' => $sql,
                    'time_ms' => round($ms, 2),
                    'memory' => $query['memory'] ?? null,
                    'count' => $query['count'] ?? null,
                ];

                if ($backtrace) {
                    $row['backtrace'] = $query['backtrace'] ?? [];
                }

                $queries[] = $row;
            }
        }

        $matched = count($queries);

        if ($sortByTime) {
            usort($queries, static fn(array $a, array $b) => $b['time_ms'] <=> $a['time_ms']);
        }

        if ($limit > 0) {
            $queries = array_slice($queries, 0, $limit);
        }

        unset($data['queries']);

        return ['total' => $total, 'matched' => $matched, 'queries' => $queries] + $data;
    }

    protected function filterProfiler(array $data, ?string $keyword, ?float $minTime, int $limit, bool $sortByTime = false): array
    {
        foreach ($data as $name => $group) {
            if (!is_array($group) || !isset($group['items'])) {
                continue;
            }

            $items = array_values(array_filter(
                (array) $group['items'],
                static fn(array $item) => (!$keyword || stripos((string) ($item['label'] ?? ''), $keyword) !== false)
                    && ($minTime === null || (float) ($item['duration'] ?? 0) >= $minTime)
            ));

            if ($sortByTime) {
                usort($items, static fn(array $a, array $b) => (float) ($b['duration'] ?? 0) <=> (float) ($a['duration'] ?? 0));
            }

            $data[$name]['matched'] = count($items);
            $data[$name]['items'] = $limit > 0 ? array_slice($items, 0, $limit) : $items;
        }

        return $data;
    }
}
