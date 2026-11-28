<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Task;

use RuntimeException;
use Windwalker\Http\HttpClient;
use Windwalker\Http\HttpClientOptions;

use function Windwalker\fs;

class DownloadTask
{
    /**
     * @param  array<string, string>  $files  Map of repo file path to destination file.
     */
    public function __construct(
        public string $repo,
        public string $ref,
        public ?string $token,
        public array $files,
        public string $target = '',
        public string $targetName = '',
    ) {}

    /**
     * @return  string[]  Written destination files.
     */
    public function __invoke(): array
    {
        $http = static::createHttpClient($this->token);
        $written = [];

        foreach ($this->files as $path => $dest) {
            $response = $http->get(
                "https://raw.githubusercontent.com/$this->repo/" . rawurlencode($this->ref) . '/'
                . implode('/', array_map('rawurlencode', explode('/', $path)))
            );

            if (!$response->isSuccess()) {
                throw new RuntimeException("Download failed ({$response->getStatusCode()}): $path");
            }

            fs($dest)->write($response->getBodyString());
            $written[] = $dest;

            echo '<info>Write</info> ' . $this->targetName . substr($dest, strlen($this->target)) . "\n";
        }

        return $written;
    }

    public static function createHttpClient(?string $token = null): HttpClient
    {
        $headers = ['Accept' => 'application/vnd.github+json'];

        if ($token) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return new HttpClient(
            new HttpClientOptions(
                headers: $headers,
                userAgent: 'lyrasoft-agents',
            )
        );
    }
}
