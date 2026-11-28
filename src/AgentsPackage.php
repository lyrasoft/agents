<?php

declare(strict_types=1);

namespace Lyrasoft\Agents;

use Lyrasoft\Agents\Command\McpCommand;
use Lyrasoft\Agents\Command\McpInstallCommand;
use Lyrasoft\Agents\Command\McpRestartCommand;
use Lyrasoft\Agents\Command\AgentsInstallCommand;
use Windwalker\Core\Application\AppClient;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Package\AbstractPackage;
use Windwalker\Core\Package\PackageInstaller;
use Windwalker\DI\Container;
use Lyrasoft\Agents\Log\LogReader;
use Windwalker\DI\ServiceProviderInterface;

class AgentsPackage extends AbstractPackage implements ServiceProviderInterface
{
    public function __construct(protected ApplicationInterface $app) {}

    public function register(Container $container): void
    {
        if ($this->app->getClient() === AppClient::CONSOLE) {
            $container->mergeParameters(
                'commands',
                [
                    'agents:mcp' => McpCommand::class,
                    'agents:mcp:install' => McpInstallCommand::class,
                    'agents:mcp:restart' => McpRestartCommand::class,
                    'agents:install' => AgentsInstallCommand::class,
                ]
            );
        }
    }

    public function install(PackageInstaller $installer): void
    {
        $installer->installConfig(__DIR__ . '/../etc/*.php', 'config');
    }
}
