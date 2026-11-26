<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Symfony\Component\Console\Command\Command;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\Input\InputOption;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;

#[CommandWrapper(description: 'Add the Windwalker docs search MCP server to an MCP config file.')]
class AgentsMcpWindwalkerCommand implements CommandInterface
{
    public const string SERVER_NAME = 'windwalker-docs';

    public const string SERVER_URL = 'https://docs-search.windwalker.io/mcp';

    public function __construct(protected ApplicationInterface $app) {}

    public function configure(Command $command): void
    {
        $command->addOption(
            'file',
            'f',
            InputOption::VALUE_REQUIRED,
            'MCP config file, relative to the project root.',
            '.github/mcp.json'
        );

        $command->addOption(
            'force',
            null,
            InputOption::VALUE_NONE,
            'Overwrite the server if it already exists.'
        );
    }

    public function execute(IOInterface $io): int
    {
        $file = $this->app->path('@root/' . ltrim((string) $io->getOption('file'), '/'));

        $config = [];

        if (is_file($file)) {
            $config = json_decode((string) file_get_contents($file), true);

            if (!is_array($config)) {
                $io->errorStyle()->error("Invalid JSON in: {$file}");

                return static::FAILURE;
            }
        }

        if (isset($config['servers'][static::SERVER_NAME]) && !$io->getOption('force')) {
            $io->writeln('Server already exists, use --force to overwrite: ' . static::SERVER_NAME);

            return static::SUCCESS;
        }

        $config['servers'][static::SERVER_NAME] = static::serverDefinition();

        $dir = dirname($file);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(
            $file,
            json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );

        $io->writeln("<info>Added `" . static::SERVER_NAME . "` MCP server to {$file}</info>");

        return static::SUCCESS;
    }

    public static function serverDefinition(): array
    {
        return [
            'type' => 'http',
            'url' => static::SERVER_URL,
            'x-metadata' => [
                'plugin' => [
                    'id' => 'io.windwalker.docs',
                    'name' => 'Windwalker Docs',
                    'publisher' => 'Windwalker',
                    'description' => 'Windwalker Docs MCP server providing documentation search.',
                ],
            ],
        ];
    }
}
