<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Lyrasoft\Agents\Task\DownloadTask;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Task\TaskRunner;
use Windwalker\Core\Task\TaskRunnerOptions;
use Windwalker\Http\HttpClient;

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
            'The language directory.',
            'zh-TW'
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
            'GitHub token for private repos or rate limits. Defaults to env GITHUB_TOKEN.'
        );
        $command->addOption(
            'no-link',
            null,
            InputOption::VALUE_NONE,
            'Do not create .github/copilot-instructions.md.'
        );
        $command->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing files.');
    }

    public function execute(IOInterface $io): int
    {
        $repos = (array) $io->getArgument('repo') ?: ['lyrasoft/skills'];
        $ref = (string) $io->getOption('ref');
        $lang = trim((string) $io->getOption('lang'), '/');
        $base = 'files/' . $lang . '/';
        $paths = collect((array) $io->getOption('path'))
            ->map(static fn(string $path) => trim($path, '/'))
            ->filter()
            ->values()
            ->dump();

        if ($io->getOption('skills')) {
            $paths[] = 'skills';
        }

        $targetName = trim((string) $io->getOption('target'), '/');
        $force = (bool) $io->getOption('force');
        $token = $io->getOption('token');

        if (!$token) {
            $token = (string) env('GITHUB_TOKEN');
        }

        $root = $this->app->path('@root');
        $target = $root . '/' . $targetName;
        $http = DownloadTask::createHttpClient($token);

        $written = 0;
        $skipped = 0;

        foreach ($repos as $repo) {
            $result = $this->installRepo($io, $http, $repo, $ref, $base, $paths, $target, $targetName, $force, $token);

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
            $this->linkCopilotInstructions($io, $root, $targetName);
        }

        $io->writeln("Installed $written file(s), skipped $skipped.");

        return 0;
    }

    /**
     * @param  string[]  $paths
     *
     * @return  array{int, int}|null  [written, skipped], or null on failure.
     */
    protected function installRepo(
        IOInterface $io,
        HttpClient $http,
        string $repo,
        string $ref,
        string $base,
        array $paths,
        string $target,
        string $targetName,
        bool $force,
        ?string $token
    ): ?array {
        try {
            $tree = $http->get(
                "https://api.github.com/repos/$repo/git/trees/" . rawurlencode($ref) . '?recursive=1'
            );

            if (!$tree->isSuccess()) {
                throw new RuntimeException('GitHub API request failed: ' . $tree->getStatusCode());
            }

            $items = $tree->jsonDecode(true)['tree'] ?? [];
        } catch (RuntimeException $e) {
            $io->errorStyle()->error($e->getMessage());

            return null;
        }

        $skipped = 0;
        $downloads = [];

        foreach ($items as $item) {
            if ($item['type'] !== 'blob' || !str_starts_with($item['path'], $base)) {
                continue;
            }

            $relative = substr($item['path'], strlen($base));

            if (!$this->matchPaths($relative, $paths)) {
                continue;
            }

            $dest = fs($target . '/' . $relative);

            if ($dest->exists() && !$force) {
                $skipped++;
                $io->writeln("<comment>Skip</comment> $targetName/$relative");

                continue;
            }

            $downloads[$item['path']] = $target . '/' . $relative;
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
            fn(array $files) => new DownloadTask(
                repo: $repo,
                ref: $ref,
                token: $token,
                files: $files,
                target: $target,
                targetName: $targetName,
            ),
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
