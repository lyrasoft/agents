<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Lyrasoft\Agents\Task\DownloadTask;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Process\ExecutableFinder;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Task\TaskRunner;
use Windwalker\Core\Task\TaskRunnerOptions;
use Windwalker\Filesystem\Path;

use function Windwalker\collect;
use function Windwalker\fs;

#[CommandWrapper(description: 'Install the agents document set from a GitHub repo into the .agents directory.')]
class AgentsInstallCommand implements CommandInterface
{
    protected const int CONCURRENCY = 6;

    public function __construct(
        protected ApplicationInterface $app,
        protected TaskRunner $taskRunner,
    ) {}

    public function configure(Command $command): void
    {
        $command->addArgument(
            'repo',
            InputArgument::IS_ARRAY,
            'The GitHub repos (owner/name). Defaults to lyrasoft/skills.'
        );
        $command->addOption(
            'ref',
            null,
            InputOption::VALUE_REQUIRED,
            'The branch, tag or commit.',
            'staging'
        );
        $command->addOption(
            'path',
            'p',
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Sub paths inside files/{lang} to install. Empty means all.'
        );
        $command->addOption(
            'skills',
            's',
            InputOption::VALUE_NONE,
            'Only install the skills directory.'
        );
        $command->addOption(
            'lang',
            'l',
            InputOption::VALUE_REQUIRED,
            'The language directory. Asks interactively when omitted.'
        );
        $command->addOption(
            'target',
            't',
            InputOption::VALUE_REQUIRED,
            'The install directory, relative to the project root.',
            '.agents'
        );
        $command->addOption(
            'token',
            null,
            InputOption::VALUE_REQUIRED,
            'GitHub token for private repos or rate limits. Defaults to env GITHUB_TOKEN or the cached ~/.lyra/.github.token.'
        );
        $command->addOption(
            'no-link',
            null,
            InputOption::VALUE_NONE,
            'Do not write instruction links in AGENTS.md, REVIEW.md or .github/copilot-instructions.md.'
        );
        $command->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing files.');
    }

    public function execute(IOInterface $io): int
    {
        $gh = new ExecutableFinder()->find('gh');
        $repos = (array) $io->getArgument('repo') ?: ['lyrasoft/skills'];
        $ref = (string) $io->getOption('ref');
        $lang = $this->resolveLang($io);
        $base = 'files/' . $lang . '/';
        $paths = collect((array) $io->getOption('path'))
            ->map(static fn(string $path) => trim($path, '/\\'))
            ->filter()
            ->values()
            ->dump();

        if ($io->getOption('skills')) {
            $paths[] = 'skills';
        }

        $targetName = Path::normalize((string) $io->getOption('target'), '/');

        if ($targetName === ''
            || str_starts_with($targetName, '/')
            || preg_match('/^[A-Za-z]:/', $targetName)
            || $this->hasUnsafePathSegments($targetName)
        ) {
            $io->errorStyle()->error('The install target must be a relative path inside the project.');

            return 1;
        }

        $targetName = trim($targetName, '/');

        if ($targetName === '') {
            $io->errorStyle()->error('The install target must be a relative path inside the project.');

            return 1;
        }

        $repoPattern = '/^[A-Za-z0-9](?:[A-Za-z0-9_.-]*[A-Za-z0-9])?\/'
            . '[A-Za-z0-9](?:[A-Za-z0-9_.-]*[A-Za-z0-9])?$/';

        foreach ($repos as $repo) {
            if (!preg_match($repoPattern, $repo)) {
                $io->errorStyle()->error("Invalid GitHub repository: $repo");

                return 1;
            }
        }

        $force = (bool) $io->getOption('force');
        $token = $io->getOption('token') ?: (string) env('GITHUB_TOKEN') ?: $this->readCachedToken();

        $root = Path::normalize($this->app->path('@root'), '/');
        $target = Path::normalize($root . '/' . $targetName, '/');

        $written = 0;
        $skipped = 0;

        foreach ($repos as $repo) {
            $result = $this->installRepo(
                $io,
                $gh,
                $repo,
                $ref,
                $base,
                $paths,
                $target,
                $targetName,
                $force,
                $token
            );

            if ($result === null) {
                return 1;
            }

            $written += $result[0];
            $skipped += $result[1];
        }

        if ($written === 0 && $skipped === 0) {
            $io->errorStyle()->error('No files found.');

            return 1;
        }

        if (!$io->getOption('no-link')) {
            $this->linkAgentsInstructions($io, $root, $targetName);
            $this->linkReviewInstructions($io, $root, $targetName);
            $this->linkCopilotInstructions($io, $root, $targetName);
        }

        $io->writeln("Installed $written file(s), skipped $skipped.");

        return 0;
    }

    /**
     * Resolve the language directory from --lang, asking interactively when it is omitted.
     */
    protected function resolveLang(IOInterface $io): string
    {
        $lang = trim((string) $io->getOption('lang'), '/\\');

        if ($lang !== '') {
            return $lang;
        }

        // Non-interactive runs keep the previous default.
        if (!$io->isInteractive()) {
            return 'zh-TW';
        }

        return (string) $io->askSelect(
            'Select the language of the agents documents to install:',
            [
                'zh-TW' => 'zh-TW (繁體中文)',
                'en' => 'en (English)',
            ],
            'zh-TW'
        );
    }

    /**
     * Fetch the repo file tree, preferring `gh api` and falling back to HTTP.
     *
     * @return  array{array<int, mixed>, bool}|null  [items, usedGh], or null on failure.
     */
    protected function fetchTree(IOInterface $io, ?string $gh, string $repo, string $ref, ?string &$token): ?array
    {
        $endpoint = "repos/$repo/git/trees/" . rawurlencode($ref) . '?recursive=1';

        if ($gh !== null) {
            $body = DownloadTask::ghApi($gh, $endpoint);
            $tree = $body === null ? null : json_decode($body, true);

            if (is_array($tree) && is_array($tree['tree'] ?? null)) {
                return [$tree['tree'], true];
            }

            $io->errorStyle()->warning('gh api failed or returned an invalid tree. Falling back to HTTP.');
        }

        $cacheNewToken = false;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $response = DownloadTask::createHttpClient($token)->get("https://api.github.com/$endpoint");
            } catch (RuntimeException $e) {
                $io->errorStyle()->error($e->getMessage());

                return null;
            }

            if ($response->isSuccess()) {
                if ($cacheNewToken && $token !== null) {
                    $this->cacheToken($token);
                    $io->writeln('<info>Cached</info> GitHub token.');
                }

                $tree = json_decode($response->getBodyString(), true);

                if (!is_array($tree) || !is_array($tree['tree'] ?? null)) {
                    $io->errorStyle()->error('GitHub tree response does not contain a file tree.');

                    return null;
                }

                return [$tree['tree'], false];
            }

            if ($attempt === 0 && ($response->getStatusCode() === 401 || $this->isRateLimited($response))) {
                if ($response->getStatusCode() === 401) {
                    $io->errorStyle()->warning('GitHub token is invalid or expired.');

                    if ($token !== null && $token === $this->readCachedToken()) {
                        $this->clearCachedToken();
                    }
                } else {
                    $io->errorStyle()->warning('GitHub API rate limit reached.');
                }

                if ($io->isInteractive()
                    && $io->askConfirmation('Provide a GitHub token and retry? [y/N] ', false)
                ) {
                    $question = new Question('GitHub token: ');
                    $question->setHiddenFallback(false);
                    $newToken = trim((string) $io->askAndHideAnswer($question));

                    if ($newToken === '') {
                        $io->errorStyle()->error('No GitHub token was provided.');

                        return null;
                    }

                    $token = $newToken;
                    $cacheNewToken = true;

                    continue;
                }
            }

            $io->errorStyle()->error('GitHub API request failed: ' . $response->getStatusCode());

            return null;
        }

        return null;
    }

    protected function tokenCachePath(): ?string
    {
        $home = getenv('HOME') ?: getenv('USERPROFILE');

        return $home
            ? Path::normalize(Path::normalize($home, '/') . '/.lyra/.github.token', '/')
            : null;
    }

    protected function readCachedToken(): ?string
    {
        $path = $this->tokenCachePath();

        if ($path === null || is_link($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $token = trim((string) file_get_contents($path));

        return $token === '' ? null : $token;
    }

    protected function cacheToken(string $token): void
    {
        $path = $this->tokenCachePath();

        if ($path === null || is_link($path)) {
            return;
        }

        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }

        $oldUmask = umask(0077);

        try {
            file_put_contents($path, $token . "\n");
        } finally {
            umask($oldUmask);
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            chmod($path, 0600);
        }
    }

    protected function clearCachedToken(): void
    {
        $path = $this->tokenCachePath();

        if ($path !== null && is_file($path) && !is_link($path)) {
            unlink($path);
        }
    }

    protected function isRateLimited(ResponseInterface $response): bool
    {
        $status = $response->getStatusCode();

        if ($status === 429) {
            return true;
        }

        if ($status !== 403) {
            return false;
        }

        $body = json_decode((string) $response->getBody(), true);

        return $response->getHeaderLine('X-RateLimit-Remaining') === '0'
            || (is_array($body) && is_string($body['message'] ?? null)
                && stripos($body['message'], 'rate limit') !== false);
    }

    /**
     * @param  string[]  $paths
     *
     * @return  array{int, int}|null  [written, skipped], or null on failure.
     */
    protected function installRepo(
        IOInterface $io,
        ?string $gh,
        string $repo,
        string $ref,
        string $base,
        array $paths,
        string $target,
        string $targetName,
        bool $force,
        ?string &$token
    ): ?array {
        $fetched = $this->fetchTree($io, $gh, $repo, $ref, $token);

        if ($fetched === null) {
            return null;
        }

        [$items, $useGh] = $fetched;

        $skipped = 0;
        $downloads = [];
        $shas = [];

        foreach ($items as $item) {
            if (!is_array($item)
                || ($item['type'] ?? null) !== 'blob'
                || !is_string($item['path'] ?? null)
                || !str_starts_with($item['path'], $base)
            ) {
                continue;
            }

            $relative = substr($item['path'], strlen($base));

            if ($relative === '' || $this->hasUnsafePathSegments($relative) || !$this->matchPaths($relative, $paths)) {
                continue;
            }

            $dest = fs($target . '/' . $relative);

            if ($dest->exists() && !$force) {
                $skipped++;
                $io->writeln("<comment>[Skip]</comment> $targetName/$relative");

                continue;
            }

            $downloads[$item['path']] = $target . '/' . $relative;

            if (is_string($item['sha'] ?? null)) {
                $shas[$item['path']] = $item['sha'];
            }
        }

        if ($downloads === []) {
            return [0, $skipped];
        }

        // Distribute files round-robin into at most self::CONCURRENCY child processes.
        $tasks = [];
        $i = 0;

        foreach ($downloads as $path => $dest) {
            $tasks[$i++ % self::CONCURRENCY][$path] = $dest;
        }

        $tasks = array_map(
            function (array $files) use ($repo, $ref, $token, $target, $targetName, $gh, $useGh, $shas) {
                return new DownloadTask(
                    repo: $repo,
                    ref: $ref,
                    token: $token,
                    files: $files,
                    target: $target,
                    targetName: $targetName,
                    gh: $useGh ? $gh : null,
                    shas: array_intersect_key($shas, $files),
                );
            },
            $tasks
        );

        $results = $this->taskRunner->runMultiple(
            $tasks,
            new TaskRunnerOptions(
                timeout: 300,
                onOutput: static function (string|int|null $name, string $type, string $chunk) use ($io): void {
                    $io->write($chunk);
                }
            )
        )->wait();

        $written = 0;
        $failed = false;

        foreach ($results as $settled) {
            if ($settled->status->isRejected()) {
                $io->errorStyle()->error($settled->value->getMessage());
                $failed = true;

                continue;
            }

            $written += count($settled->value->value);
        }

        return $failed ? null : [$written, $skipped];
    }

    /**
     * @param  string[]  $paths
     */
    protected function matchPaths(string $relative, array $paths): bool
    {
        if ($paths === []) {
            return true;
        }

        foreach ($paths as $path) {
            if ($relative === $path || str_starts_with($relative, $path . '/')) {
                return true;
            }
        }

        return false;
    }

    protected function hasUnsafePathSegments(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_contains($path, '\\')
            || in_array('..', explode('/', $path), true);
    }

    protected function linkAgentsInstructions(IOInterface $io, string $root, string $targetName): void
    {
        $file = fs($root . '/AGENTS.md');

        if ($file->exists() || is_link($root . '/AGENTS.md')) {
            return;
        }

        $file->write('@' . $targetName . "/main.instructions.md\n");
        $io->writeln('<info>Created</info> AGENTS.md');
    }

    protected function linkReviewInstructions(IOInterface $io, string $root, string $targetName): void
    {
        $file = fs($root . '/REVIEW.md');

        if ($file->exists() || is_link($root . '/REVIEW.md')) {
            return;
        }

        $file->write('@' . $targetName . "/instructions/review.instructions.md\n");
        $io->writeln('<info>Created</info> REVIEW.md');
    }

    protected function linkCopilotInstructions(IOInterface $io, string $root, string $targetName): void
    {
        $file = fs($root . '/.github/copilot-instructions.md');
        $link = "@../$targetName/main.instructions.md";

        if (!$file->exists()) {
            $file->write($link . "\n");
            $io->writeln('<info>Created</info> .github/copilot-instructions.md');

            return;
        }

        $content = (string) $file->read();

        if (str_contains($content, $link)) {
            return;
        }

        $file->write(rtrim($content) . "\n\n" . $link . "\n");
        $io->writeln('<info>Updated</info> .github/copilot-instructions.md');
    }
}
