<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Filesystem\Path;

#[CommandWrapper(description: 'Install the MCP server into the mcpServers of this project, or print the config.')]
class McpInstallCommand implements CommandInterface
{
    public function __construct(protected ApplicationInterface $app) {}

    public function configure(Command $command): void
    {
        $command->addOption('print', 'p', InputOption::VALUE_NONE, 'Only print the config, do not write any file.');
        $command->addOption(
            'file',
            'f',
            InputOption::VALUE_REQUIRED,
            'The MCP config file, relative to the project root. Asked interactively if omitted.'
        );
        $command->addOption(
            'target',
            't',
            InputOption::VALUE_REQUIRED,
            'Choose the target without asking: copilot (1) = .github/mcp.json, claude (2) = .mcp.local.json, relative (3) = .mcp.json with a relative path.'
        );
        $command->addOption(
            'key',
            'k',
            InputOption::VALUE_REQUIRED,
            'The servers key in the config file. Defaults to the key of the chosen target.'
        );
        $command->addOption(
            'id',
            null,
            InputOption::VALUE_REQUIRED,
            'The entry id under the servers key.',
            'windwalker-mcp'
        );
        $command->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite the entry if it already exists.');
        $command->addOption('php', null, InputOption::VALUE_REQUIRED, 'The PHP binary to run.', 'php');
        $command->addOption('name', null, InputOption::VALUE_REQUIRED, 'Forwarded to agents:mcp --name.');
        $command->addOption(
            'search-endpoint',
            'S',
            InputOption::VALUE_REQUIRED,
            'Forwarded to agents:mcp --search-endpoint.'
        );
        $command->addOption(
            'chat-endpoint',
            'C',
            InputOption::VALUE_REQUIRED,
            'Forwarded to agents:mcp --chat-endpoint.'
        );
    }

    public function execute(IOInterface $io): int
    {
        $id = (string) $io->getOption('id');
        $file = $io->getOption('file');
        $relative = false;
        $key = $io->getOption('key');

        if (!$file) {
            $target = $this->chooseTarget($io, $io->getOption('target'));
            $file = $target[0];
            $key ??= $target[1];
            $relative = $target[2];
        }

        $key ??= 'mcpServers';

        $root = Path::normalize($this->app->path('@root'), '/');
        $args = [$relative ? 'windwalker' : Path::normalize($root . '/windwalker', '/'), 'agents:mcp'];

        foreach (['name', 'search-endpoint', 'chat-endpoint'] as $option) {
            if ($value = $io->getOption($option)) {
                $args[] = '--' . $option . '=' . $value;
            }
        }

        $entry = [
            'type' => 'stdio',
            'command' => (string) $io->getOption('php'),
            'args' => $args,
        ];

        if ($io->getOption('print')) {
            $io->writeln(static::encode([$key => [$id => $entry]]));
            $this->warn($io, $args[0]);

            return 0;
        }

        $path = $this->resolvePath((string) $file);
        $config = [];

        if (is_file($path)) {
            $config = json_decode((string) file_get_contents($path), true);

            if (!is_array($config)) {
                $io->errorStyle()->error(sprintf('%s is not valid JSON, use --print to install manually.', $path));

                return 1;
            }
        }

        if (isset($config[$key][$id]) && !$io->getOption('force')) {
            $io->errorStyle()->error(
                sprintf('"%s" already exists in %s, use --force to overwrite.', $id, $path)
            );

            return 1;
        }

        $config[$key][$id] = $entry;

        if (!is_dir(dirname($path))) {
            if (!mkdir($concurrentDirectory = dirname($path), 0755, true) && !is_dir($concurrentDirectory)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', $concurrentDirectory));
            }
        }

        file_put_contents($path, static::encode($config) . "\n");

        $io->writeln(sprintf('Installed "%s" into %s', $id, $path));
        $this->warn($io, $args[0]);

        return 0;
    }

    /**
     * @return  array{0: string, 1: string, 2: bool}
     */
    protected function chooseTarget(IOInterface $io, ?string $preset = null): array
    {
        $targets = [
            '.github/mcp.json' => ['servers', 'Copilot, absolute path, do NOT commit'],
            '.mcp.local.json' => ['mcpServers', 'Claude, absolute path, do NOT commit'],
            '.mcp.json' => ['mcpServers', 'Relative path, for non-JetBrains Copilot clients, safe to commit', true],
        ];

        $aliases = ['1' => '.github/mcp.json', 'copilot' => '.github/mcp.json', '2' => '.mcp.local.json', 'claude' => '.mcp.local.json', '3' => '.mcp.json', 'relative' => '.mcp.json'];

        if ($preset !== null) {
            $file = $aliases[strtolower($preset)] ?? null;

            if (!$file) {
                throw new \InvalidArgumentException('--target must be one of: copilot, claude, relative, 1, 2, 3.');
            }

            return [$file, $targets[$file][0], $targets[$file][2] ?? false];
        }

        $options = [];

        foreach ($targets as $file => [, $label]) {
            $options[count($options) + 1] = sprintf('%s (%s)', $file, $label);
        }

        $io->writeln(
            'Note: option 3 writes a relative path (command is run from the project root), which works for '
            . 'clients that start servers in the workspace folder, e.g. VS Code / non-JetBrains Copilot. '
            . 'JetBrains Copilot does not resolve it, use 1 or 2 there.'
        );
        $answer = (string) $io->askSelect('Install the MCP server into which file?', $options, 1);

        // Some terminals (e.g. Windows) return the numeric key instead of the label
        $index = isset($options[(int) $answer]) && (string) (int) $answer === $answer
            ? (int) $answer
            : array_search($answer, $options, true);
        $file = array_keys($targets)[$index - 1] ?? array_key_first($targets);

        return [$file, $targets[$file][0], $targets[$file][2] ?? false];
    }

    protected function warn(IOInterface $io, string $script): void
    {
        if (!preg_match('#^(/|[A-Za-z]:[\\\\/])#', $script)) {
            return;
        }

        $io->errorStyle()->warning(
            'This config contains an absolute path and is machine specific. Do NOT commit it to git '
            . '(add it to .gitignore).'
        );
    }

    protected function resolvePath(string $path): string
    {
        $path = Path::normalize($path, '/');

        if (str_starts_with($path, '~/')) {
            return rtrim(Path::normalize((string) getenv('HOME'), '/'), '/') . substr($path, 1);
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\//', $path)) {
            return $path;
        }

        return Path::normalize($this->app->path('@root') . '/' . $path, '/');
    }

    protected static function encode(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
