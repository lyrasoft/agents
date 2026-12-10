<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Task;

use RuntimeException;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessExceptionInterface;
use Symfony\Component\Process\Process;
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
        public ?string $gh = null,
        public array $shas = [],
    ) {}

    /**
     * @return  string[]  Written destination files.
     */
    public function __invoke(): array
    {
        $http = static::createHttpClient($this->token);
        $written = [];

        foreach ($this->files as $path => $dest) {
            $content = $this->downloadByGh($path);

            if ($content === null) {
                $response = $http->get(
                    "https://raw.githubusercontent.com/$this->repo/" . rawurlencode($this->ref) . '/'
                    . implode('/', array_map('rawurlencode', explode('/', $path)))
                );

                if (!$response->isSuccess()) {
                    throw new RuntimeException("Download failed ({$response->getStatusCode()}): $path");
                }

                $content = $response->getBodyString();
            }

            $label = fs($dest)->exists() ? '<fg=cyan>[Override]</>' : '<info>[Write]</info>';
            fs($dest)->write($content);
            $written[] = $dest;

            echo $label . ' ' . $this->targetName . substr($dest, strlen($this->target)) . "\n";
        }

        return $written;
    }

    protected function downloadByGh(string $path): ?string
    {
        $sha = $this->shas[$path] ?? null;

        if ($this->gh === null || !is_string($sha) || !preg_match('/^[a-f0-9]{40,64}$/i', $sha)) {
            return null;
        }

        $output = static::ghApi($this->gh, "repos/$this->repo/git/blobs/$sha");

        if ($output === null) {
            return null;
        }

        $data = json_decode($output, true);

        if (!is_array($data) || ($data['encoding'] ?? null) !== 'base64' || !is_string($data['content'] ?? null)) {
            return null;
        }

        $content = base64_decode(str_replace(["\r", "\n"], '', $data['content']), true);

        return $content === false ? null : $content;
    }

    /**
     * Run `gh api` and return the output, or null if gh is unavailable or failed.
     */
    public static function ghApi(string $gh, string $endpoint): ?string
    {
        $process = new Process([
            $gh,
            'api',
            '--hostname',
            'github.com',
            '--header',
            'Accept: application/vnd.github+json',
            $endpoint,
        ]);
        $process->setTimeout(60);

        try {
            $process->run();
        } catch (ProcessExceptionInterface) {
            return null;
        }

        return $process->isSuccessful() ? $process->getOutput() : null;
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
