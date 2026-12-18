<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Mcp;

use Mcp\Server\Session\SessionStoreInterface;
use Symfony\Component\Uid\Uuid;

class ForeverSessionStore implements SessionStoreInterface
{
    /** @var array<string, string> */
    private array $sessions = [];

    public function exists(Uuid $id): bool
    {
        return array_key_exists($id->toRfc4122(), $this->sessions);
    }

    public function read(Uuid $id): string|false
    {
        return $this->sessions[$id->toRfc4122()] ?? false;
    }

    public function write(Uuid $id, string $data): bool
    {
        $this->sessions[$id->toRfc4122()] = $data;

        return true;
    }

    public function destroy(Uuid $id): bool
    {
        unset($this->sessions[$id->toRfc4122()]);

        return true;
    }

    public function gc(): array
    {
        return [];
    }
}
