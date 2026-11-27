<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests;

use Windwalker\Core\Testing\AbstractTestApp;

class TestApp extends AbstractTestApp
{
    protected static function getContextProviders(): array
    {
        return [];
    }
}
