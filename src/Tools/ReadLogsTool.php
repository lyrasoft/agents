<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use Lyrasoft\Agents\Log\LogReader;

class ReadLogsTool
{
    public const string NAME = 'read_logs';

    public const string DESCRIPTION = 'Query the application log files (Monolog, rotating by day). '
        . 'Filter by channel, time range, level, keyword or regex. '
        . 'Set "list_channels" to discover available channels and their date ranges. '
        . 'Entries are returned newest first and long messages (stack traces) are truncated.';

    public const int MAX_LIMIT = 200;

    public function __construct(protected LogReader $reader) {}

    /**
     * @param  bool         $listChannels  Only list available channels with their date ranges.
     * @param  string|null  $channel       Channel name, e.g. "system/console". End with "*" or "/" for a prefix match.
     * @param  string|null  $from          Start time, any date string, e.g. "2026-11-27 10:00" or "-2 hours".
     * @param  string|null  $to            End time, same format as "from".
     * @param  string[]     $levels        Exact levels to include, e.g. ["ERROR", "CRITICAL"].
     * @param  string|null  $minLevel      Minimum level, e.g. "warning" includes warning and above.
     * @param  string|null  $keyword       Case-insensitive text to search in message and context.
     * @param  string|null  $regex         Regex (no delimiters, case-insensitive) to match message and context.
     * @param  int          $limit         Max entries to return, default 50, max 200.
     * @param  bool         $oldestFirst   Sort ascending instead of newest first.
     * @param  bool         $withContext   Include context and extra data.
     * @param  int          $maxLength     Truncate each message to this many characters, 0 for no truncation.
     */
    public function handle(
        bool $listChannels = false,
        ?string $channel = null,
        ?string $from = null,
        ?string $to = null,
        array $levels = [],
        ?string $minLevel = null,
        ?string $keyword = null,
        ?string $regex = null,
        int $limit = 50,
        bool $oldestFirst = false,
        bool $withContext = true,
        int $maxLength = 1500,
    ): string {
        if ($listChannels) {
            return static::encode(array_values($this->reader->listChannels()));
        }

        $entries = $this->reader->query(
            channel: $channel,
            from: $from,
            to: $to,
            levels: $levels,
            minLevel: $minLevel,
            keyword: $keyword,
            regex: $regex,
            limit: max(1, min($limit, self::MAX_LIMIT)),
            newestFirst: !$oldestFirst,
        );

        return static::encode(static::format($entries, $withContext, $maxLength));
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    public static function format(array $entries, bool $withContext, int $maxLength): array
    {
        return array_map(
            static function (array $entry) use ($withContext, $maxLength) {
                $message = (string) $entry['message'];
                $truncated = false;

                if ($maxLength > 0 && mb_strlen($message) > $maxLength) {
                    $message = mb_substr($message, 0, $maxLength);
                    $truncated = true;
                }

                $item = [
                    'datetime' => $entry['datetime'],
                    'channel' => $entry['channel'],
                    'level' => $entry['level'],
                    'message' => $message,
                ];

                if ($truncated) {
                    $item['truncated'] = true;
                }

                if ($withContext) {
                    foreach (['context', 'extra'] as $key) {
                        if ($entry[$key] !== null) {
                            $item[$key] = $maxLength > 0 && mb_strlen($entry[$key]) > $maxLength
                                ? mb_substr($entry[$key], 0, $maxLength) . '…'
                                : $entry[$key];
                        }
                    }
                }

                return $item;
            },
            $entries
        );
    }

    public static function encode(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
