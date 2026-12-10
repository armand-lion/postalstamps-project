<?php

declare(strict_types=1);

use Tests\Support\TestEnvironmentGuard;

// Beperk toegangsrechten voor alle bestanden die tests aanmaken.
umask(0077);

require_once dirname(__DIR__).'/vendor/autoload.php';

$projectPath = dirname(__DIR__);

TestEnvironmentGuard::assertSafeBeforeBootstrap(
    $projectPath
);

TestEnvironmentGuard::mariaDbTestsEnabled();
