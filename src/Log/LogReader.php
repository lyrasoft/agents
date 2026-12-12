<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Log;

use DateTimeImmutable;
use InvalidArgumentException;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\DI\Attributes\Service;
use Windwalker\Filesystem\Path;

/**
 * Parse and query Monolog line-formatted rotating log files.
 */
#[Service]
class LogReader
{
    public const array LEVELS = [
        'DEBUG' => 100,
        'INFO' => 200,
        'NOTICE' => 250,
        'WARNING' => 300,
        'ERROR' => 400,
        'CRITICAL' => 500,
        'ALERT' => 550,
        'EMERGENCY' => 600,
    ];

    protected const string ENTRY_PATTERN = '/^\[(\d{4}-\d\d-\d\d[T ][^\]]+)\] (\S+?)\.([A-Z]+): /';

    public function __construct(protected ApplicationInterface $app) {}

    public function getLogDir(): string
    {
        return rtrim(Path::normalize($this->app->path('@logs'), '/'), '/');
    }

    /**
     * @return  array<string, array{channel: string, files: int, from: string, to: string}>
     */
    public function listChannels(): array
    {
        $channels = [];

        foreach ($this->findFiles() as $file) {
            $channel = $file['channel'];
            $channels[$channel] ??= ['channel' => $channel, 'files' => 0, 'from' => $file['date'], 'to' => $file['date']];
            $channels[$channel]['files']++;
            $channels[$channel]['from'] = min($channels[$channel]['from'], $file['date']);
            $channels[$channel]['to'] = max($channels[$channel]['to'], $file['date']);
        }

        ksort($channels);

        return $channels;
    }

    /**
     * @param  string|null  $channel  Exact channel name, or a prefix ending with "*" or "/".
     * @param  string[]     $levels   Exact levels.
     * @param  string|null  $keyword  Case-insensitive substring of message or context.
     * @param  string|null  $regex    Regex (without delimiters) matched against message and context.
     *
     * @return  array<int, array<string, mixed>>
     */
    public function query(
        ?string $channel = null,
        ?string $from = null,
        ?string $to = null,
        array $levels = [],
        ?string $minLevel = null,
        ?string $keyword = null,
        ?string $regex = null,
        int $limit = 50,
        bool $newestFirst = true,
    ): array {
        $fromTime = $from ? $this->parseTime($from, 'from') : null;
        $toTime = $to ? $this->parseTime($to, 'to') : null;

        $exact = array_map(fn(string $l) => $this->normalizeLevel($l), $levels);
        $min = $minLevel ? self::LEVELS[$this->normalizeLevel($minLevel)] : null;
        $pattern = $regex ? '/' . str_replace('/', '\/', $regex) . '/iu' : null;

        if ($pattern !== null && @preg_match($pattern, '') === false) {
            throw new InvalidArgumentException('Invalid regex.');
        }

        $matches = [];

        foreach ($this->findFiles() as $file) {
            if (!$this->matchChannel($file['channel'], $channel)) {
                continue;
            }

            // Rotation date is the file's local day; keep a day margin for timezone differences.
            $day = new DateTimeImmutable($file['date']);

            if ($fromTime && $day->modify('+2 days') < $fromTime) {
                continue;
            }

            if ($toTime && $day->modify('-1 day') > $toTime) {
                continue;
            }

            foreach ($this->parseFile($file['path']) as $entry) {
                $time = new DateTimeImmutable($entry['datetime']);

                if (($fromTime && $time < $fromTime) || ($toTime && $time > $toTime)) {
                    continue;
                }

                if ($exact !== [] && !in_array($entry['level'], $exact, true)) {
                    continue;
                }

                if ($min !== null && (self::LEVELS[$entry['level']] ?? 0) < $min) {
                    continue;
                }

                $haystack = $entry['message'] . ' ' . ($entry['context'] ?? '');

                if ($keyword !== null && $keyword !== '' && stripos($haystack, $keyword) === false) {
                    continue;
                }

                if ($pattern !== null && !preg_match($pattern, $haystack)) {
                    continue;
                }

                $entry['channel'] = $file['channel'];
                $entry['_ts'] = (float) $time->format('U.u');
                $matches[] = $entry;
            }
        }

        usort(
            $matches,
            static fn(array $a, array $b) => $newestFirst ? $b['_ts'] <=> $a['_ts'] : $a['_ts'] <=> $b['_ts']
        );

        $matches = array_slice($matches, 0, $limit);

        foreach ($matches as &$match) {
            unset($match['_ts']);
        }

        return $matches;
    }

    public function normalizeLevel(string $level): string
    {
        $level = strtoupper(trim($level));

        if ($level === 'WARN') {
            $level = 'WARNING';
        }

        if (!isset(self::LEVELS[$level])) {
            throw new InvalidArgumentException(
                sprintf('Unknown level "%s", available: %s.', $level, implode(', ', array_keys(self::LEVELS)))
            );
        }

        return $level;
    }

    protected function parseTime(string $value, string $name): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw new InvalidArgumentException(sprintf('Invalid "%s" date time: %s', $name, $value));
        }
    }

    protected function matchChannel(string $name, ?string $filter): bool
    {
        if ($filter === null || $filter === '') {
            return true;
        }

        if (str_ends_with($filter, '*')) {
            return str_starts_with($name, rtrim($filter, '*'));
        }

        if (str_ends_with($filter, '/')) {
            return str_starts_with($name, $filter);
        }

        return $name === $filter;
    }

    /**
     * @return  array<int, array{path: string, channel: string, date: string}>
     */
    protected function findFiles(): array
    {
        $dir = $this->getLogDir();

        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            $filePath = Path::normalize($file->getPathname(), '/');
            $relative = substr($filePath, strlen($dir) + 1);

            if (!preg_match('#^(.+)-(\d{4}-\d\d-\d\d)\.log$#', $relative, $m)) {
                continue;
            }

            $files[] = [
                'path' => Path::normalize($file->getPathname(), '/'),
                'channel' => $m[1],
                'date' => $m[2],
            ];
        }

        return $files;
    }

    /**
     * @return  \Generator<array{datetime: string, level: string, message: string, context: ?string, extra: ?string}>
     */
    protected function parseFile(string $path): \Generator
    {
        $handle = fopen($path, 'rb');

        if (!$handle) {
            return;
        }

        $current = null;

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");

            if (preg_match(self::ENTRY_PATTERN, $line, $m)) {
                if ($current !== null) {
                    yield $this->finalize($current);
                }

                $current = [
                    'datetime' => $m[1],
                    'level' => $m[3],
                    'raw' => substr($line, strlen($m[0])),
                ];

                continue;
            }

            if ($current !== null) {
                $current['raw'] .= "\n" . $line;
            }
        }

        if ($current !== null) {
            yield $this->finalize($current);
        }

        fclose($handle);
    }

    /**
     * Split "message {context} {extra}" into parts.
     */
    protected function finalize(array $entry): array
    {
        $raw = rtrim($entry['raw']);
        $extra = null;
        $context = null;

        if (preg_match('/ (\[\]|\{\}|\[.*\]|\{.*\})$/s', $raw, $m, PREG_OFFSET_CAPTURE)
            && json_decode($m[1][0]) !== null) {
            $extra = $m[1][0] === '[]' || $m[1][0] === '{}' ? null : $m[1][0];
            $raw = substr($raw, 0, $m[0][1]);
        }

        $offset = strlen($raw);

        while (($pos = strrpos(substr($raw, 0, $offset), ' {')) !== false) {
            $candidate = substr($raw, $pos + 1);

            if (is_array(json_decode($candidate, true))) {
                $context = $candidate === '{}' ? null : $candidate;
                $raw = substr($raw, 0, $pos);
                break;
            }

            $offset = $pos;
        }

        return [
            'datetime' => $entry['datetime'],
            'level' => $entry['level'],
            'message' => $raw,
            'context' => $context,
            'extra' => $extra,
        ];
    }
}
