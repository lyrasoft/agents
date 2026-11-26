<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tests;

use Lyrasoft\Agents\AgentsPackage;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Package\AbstractPackage;

class AgentsPackageTest extends TestCase
{
    public function testPackageClass(): void
    {
        $this->assertInstanceOf(AbstractPackage::class, new AgentsPackage());
    }
}
