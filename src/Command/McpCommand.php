<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Command;

use Lyrasoft\Agents\Event\BuildMcpServerEvent;
use Lyrasoft\Agents\Mcp\ForeverSessionStore;
use Lyrasoft\Agents\Mcp\RestartWatcher;
use Lyrasoft\Agents\Tools\ApplicationInfoTool;
use Lyrasoft\Agents\Tools\ChatTool;
use Lyrasoft\Agents\Tools\DatabaseConnectionsTool;
use Lyrasoft\Agents\Tools\DatabaseQueryTool;
use Lyrasoft\Agents\Tools\DatabaseSchemaTool;
use Lyrasoft\Agents\Tools\DebuggerDataTool;
use Lyrasoft\Agents\Tools\DebuggerHistoryTool;
use Lyrasoft\Agents\Tools\LastErrorTool;
use Lyrasoft\Agents\Tools\ReadLogsTool;
use Lyrasoft\Agents\Tools\SearchTool;
use Mcp\Server\Server;
use Mcp\Server\Transport\StdioTransport;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;

#[CommandWrapper(description: 'Run a stdio MCP server that searches the Windwalker docs.')]
class McpCommand implements CommandInterface
{
    public const string SEARCH_URL = SearchTool::ENDPOINT;

    public const string SERVER_NAME = 'windwalker-mcp';

    public const string LOG_CHANNEL = 'system/mcp';

    public const string CHAT_URL = ChatTool::ENDPOINT;

    public function __construct(protected ApplicationInterface $app) {}

    public function configure(Command $command): void
    {
        $command->addOption(
            'name',
            null,
            InputOption::VALUE_REQUIRED,
            'The MCP server name.',
            static::SERVER_NAME
        );

        $command->addOption(
            'search-endpoint',
            'S',
            InputOption::VALUE_REQUIRED,
            'The docs search API URL.',
            static::SEARCH_URL
        );

        $command->addOption(
            'chat-endpoint',
            'C',
            InputOption::VALUE_REQUIRED,
            'The docs chat completions API endpoint URL.',
            static::CHAT_URL
        );
    }

    public function execute(IOInterface $io): int
    {
        $search = $this->app->make(
            SearchTool::class,
            ['endpoint' => (string) ($io->getOption('search-endpoint') ?: static::SEARCH_URL)]
        );
        $chat = $this->app->make(
            ChatTool::class,
            ['endpoint' => (string) ($io->getOption('chat-endpoint') ?: static::CHAT_URL)]
        );

        $logger = $this->app->retrieve(LoggerInterface::class, tag: static::LOG_CHANNEL);

        $builder = Server::builder()
            ->setLogger($logger)
            ->setSession(new ForeverSessionStore())
            ->setServerInfo((string) ($io->getOption('name') ?: static::SERVER_NAME), '1.0.0')
            ->addTool(
                $search->handle(...),
                name: SearchTool::NAME,
                description: SearchTool::DESCRIPTION,
            )
            ->addTool(
                $chat->handle(...),
                name: ChatTool::NAME,
                description: ChatTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(ApplicationInfoTool::class)->handle(...),
                name: ApplicationInfoTool::NAME,
                description: ApplicationInfoTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(DatabaseConnectionsTool::class)->handle(...),
                name: DatabaseConnectionsTool::NAME,
                description: DatabaseConnectionsTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(DatabaseQueryTool::class)->handle(...),
                name: DatabaseQueryTool::NAME,
                description: DatabaseQueryTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(DatabaseSchemaTool::class)->handle(...),
                name: DatabaseSchemaTool::NAME,
                description: DatabaseSchemaTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(LastErrorTool::class)->handle(...),
                name: LastErrorTool::NAME,
                description: LastErrorTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(ReadLogsTool::class)->handle(...),
                name: ReadLogsTool::NAME,
                description: ReadLogsTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(DebuggerHistoryTool::class)->handle(...),
                name: DebuggerHistoryTool::NAME,
                description: DebuggerHistoryTool::DESCRIPTION,
            )
            ->addTool(
                $this->app->make(DebuggerDataTool::class)->handle(...),
                name: DebuggerDataTool::NAME,
                description: DebuggerDataTool::DESCRIPTION,
            );

        $this->app->emit(new BuildMcpServerEvent($builder));

        return $builder->build()->run(
            new StdioTransport(logger: $logger, runnerControl: new RestartWatcher(RestartWatcher::getDefaultFile()))
        );
    }
}
