<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use Lyrasoft\Agents\Log\LogReader;

class LastErrorTool
{
    public const string NAME = 'last_error';

    public const string DESCRIPTION = 'Get the most recent error entries (level ERROR or above) from the application logs, '
        . 'including the full stack trace by default.';

    public function __construct(protected LogReader $reader) {}

    /**
     * @param  int          $count      Number of latest errors to return.
     * @param  string|null  $channel    Limit to a channel, e.g. "system/error". Omit to search all channels.
     * @param  string|null  $since      Only errors after this time, e.g. "-1 hour".
     * @param  int          $maxLength  Truncate each message to this many characters, 0 for no truncation.
     */
    public function handle(
        int $count = 1,
        ?string $channel = null,
        ?string $since = null,
        int $maxLength = 6000,
    ): string {
        $entries = $this->reader->query(
            channel: $channel,
            from: $since,
            minLevel: 'ERROR',
            limit: max(1, min($count, 20)),
        );

        if ($entries === []) {
            return 'No error found in logs.';
        }

        return ReadLogsTool::encode(ReadLogsTool::format($entries, true, $maxLength));
    }
}
