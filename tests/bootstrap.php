<?php

declare(strict_types=1);

$autoload = __DIR__ . '/../vendor/autoload.php';

if (!file_exists($autoload)) {
    // Developed inside a host app: vendor/lyrasoft/agents/tests
    $autoload = __DIR__ . '/../../../autoload.php';
}

require_once $autoload;
