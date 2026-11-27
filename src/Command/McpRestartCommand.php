<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Lyrasoft\Agents\Mcp\RestartWatcher;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;

use function Windwalker\chronos;
use function Windwalker\fs;

#[CommandWrapper(description: 'Send restart signal to running MCP servers.')]
class McpRestartCommand implements CommandInterface
{
    public function configure(Command $command): void
    {
        $command->addArgument(
            'time',
            InputArgument::OPTIONAL,
            'The time to restart all MCP servers.',
            'now'
        );
    }

    public function execute(IOInterface $io): int
    {
        $time = $io->getArgument('time');

        fs(RestartWatcher::getDefaultFile())->write((string) chronos($time)->toUnix());

        $io->writeln('Sent restart signal to all MCP servers.');

        return 0;
    }
}
