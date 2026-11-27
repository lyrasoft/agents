<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use RuntimeException;

class ChatTool
{
    public const string NAME = 'chat';

    public const string DESCRIPTION = 'Ask a question about Windwalker and get an AI answer based on the official docs.';

    public const string ENDPOINT = 'https://docs-search.windwalker.io/chat/completions';

    public function __construct(protected string $endpoint = self::ENDPOINT) {}

    /**
     * @param  string  $question  Question to ask.
     */
    public function handle(string $question): string
    {
        $context = stream_context_create(
            [
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => json_encode(
                        ['messages' => [['role' => 'user', 'content' => $question]], 'stream' => false]
                    ),
                    'timeout' => 60,
                ],
            ]
        );

        $result = @file_get_contents($this->endpoint, false, $context);

        if ($result === false) {
            throw new RuntimeException('Unable to reach the Windwalker docs chat API.');
        }

        $data = json_decode($result, true);

        return $data['choices'][0]['message']['content'] ?? $result;
    }
}
