<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests;

use Lyrasoft\Agents\AgentsPackage;
use Lyrasoft\Agents\Command\McpWindwalkerCommand;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Package\AbstractPackage;

class AgentsPackageTest extends TestCase
{
    public function testPackageClass(): void
    {
        $app = $this->createStub(ApplicationInterface::class);

        $this->assertInstanceOf(AbstractPackage::class, new AgentsPackage($app));
    }

    public function testSearchUrl(): void
    {
        $this->assertSame('https://docs-search.windwalker.io/search', McpWindwalkerCommand::SEARCH_URL);
    }
}
