<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use Windwalker\Core\Factory\DatabaseServiceFactory;

class DatabaseConnectionsTool
{
    public const string NAME = 'database_connections';

    public const string DESCRIPTION = 'List the available database connections of the application.';

    public function __construct(protected DatabaseServiceFactory $factory) {}

    public function handle(): string
    {
        $connections = (array) $this->factory->config('connections');
        $default = $this->factory->getDefaultName();
        $list = [];

        foreach ($connections as $name => $conn) {
            $list[] = [
                'name' => $name,
                'default' => $name === $default,
                'driver' => is_array($conn) && is_string($conn['driver'] ?? null) ? $conn['driver'] : null,
            ];
        }

        return json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
