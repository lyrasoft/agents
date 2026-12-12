<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use Composer\InstalledVersions;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Filesystem\Path;

class ApplicationInfoTool
{
    public const string NAME = 'application_info';

    public const string DESCRIPTION = 'Get information about the current Windwalker application: '
        . 'environment, paths, PHP/framework versions, installed Windwalker/LYRASOFT packages and console commands.';

    public function __construct(protected ApplicationInterface $app) {}

    /**
     * @param  bool  $includeCommands  Include the list of registered console commands.
     */
    public function handle(bool $includeCommands = true): string
    {
        $info = [
            'app_name' => $this->app->getAppName(),
            'client' => $this->app->getClient()->name,
            'type' => $this->app->getType()->name,
            'mode' => $this->app->getMode(),
            'debug' => $this->app->isDebug(),
            'verbosity' => $this->app->getVerbosity()->name,
            'maintenance' => $this->app->isMaintenance(),
            'php_version' => PHP_VERSION,
            'windwalker' => $this->getWindwalkerVersion(),
            'root_path' => Path::normalize($this->app->path('@root'), '/'),
            'paths' => [
                'source' => Path::normalize($this->app->path('@source'), '/'),
                'etc' => Path::normalize($this->app->path('@etc'), '/'),
                'resources' => Path::normalize($this->app->path('@resources'), '/'),
                'views' => Path::normalize($this->app->path('@views'), '/'),
                'public' => Path::normalize($this->app->path('@public'), '/'),
                'routes' => Path::normalize($this->app->path('@routes'), '/'),
                'migrations' => Path::normalize($this->app->path('@migrations'), '/'),
                'logs' => Path::normalize($this->app->path('@logs'), '/'),
                'vendor' => Path::normalize($this->app->path('@vendor'), '/'),
            ],
            'packages' => $this->getPackages(),
        ];

        if ($includeCommands) {
            $info['commands'] = $this->getCommands();
        }

        return json_encode($info, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    protected function getWindwalkerVersion(): array
    {
        $name = 'windwalker/core';
        $info = [
            'version' => InstalledVersions::getPrettyVersion($name),
            'reference' => InstalledVersions::getReference($name),
        ];

        // A path/vcs install (e.g. dev-master) has no real version number, try git tags
        $path = InstalledVersions::getInstallPath($name);

        if ($path && is_dir($path . '/.git')) {
            $describe = @exec('git -C ' . escapeshellarg($path) . ' describe --tags 2>/dev/null');

            if ($describe) {
                $info['git_describe'] = $describe;
            }
        }

        return $info;
    }

    protected function getPackages(): array
    {
        $packages = [];

        foreach (InstalledVersions::getInstalledPackages() as $name) {
            if (!str_starts_with($name, 'windwalker/') && !str_starts_with($name, 'lyrasoft/')) {
                continue;
            }

            $version = InstalledVersions::getPrettyVersion($name);

            // Sub-packages replaced by windwalker/core have no version
            if ($version !== null) {
                $packages[$name] = $version;
            }
        }

        ksort($packages);

        return $packages;
    }

    protected function getCommands(): array
    {
        $commands = $this->app->config('commands');

        return is_array($commands) ? array_keys($commands) : [];
    }
}
