<?php

use Tests\Support\TestEnvironmentGuard;

beforeEach(function () {
    $this->projectPath = sys_get_temp_dir()
        .'/postzegels-guard-'.bin2hex(random_bytes(8));

    mkdir($this->projectPath.'/bootstrap', 0700, true);

    file_put_contents($this->projectPath.'/artisan', '');
    file_put_contents($this->projectPath.'/composer.json', '{}');
    file_put_contents($this->projectPath.'/bootstrap/app.php', '');
});

afterEach(function () {
    if (! isset($this->projectPath) || ! is_dir($this->projectPath)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $this->projectPath,
            FilesystemIterator::SKIP_DOTS
        ),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir() && ! $item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($this->projectPath);
});

test('een geldige Laravel projectmap wordt geaccepteerd', function () {
    expect(fn () => TestEnvironmentGuard::assertProjectPath(
        $this->projectPath
    ))->not->toThrow(RuntimeException::class);
});

test('een lege projectmap wordt geweigerd', function () {
    expect(fn () => TestEnvironmentGuard::assertProjectPath(''))
        ->toThrow(RuntimeException::class);
});

test('een niet bestaande projectmap wordt geweigerd', function () {
    expect(fn () => TestEnvironmentGuard::assertProjectPath(
        $this->projectPath.'/bestaat-niet'
    ))->toThrow(RuntimeException::class);
});

test('een project zonder artisan bestand wordt geweigerd', function () {
    unlink($this->projectPath.'/artisan');

    expect(fn () => TestEnvironmentGuard::assertProjectPath(
        $this->projectPath
    ))->toThrow(RuntimeException::class);
});

test('een project zonder bootstrap bestand wordt geweigerd', function () {
    unlink($this->projectPath.'/bootstrap/app.php');

    expect(fn () => TestEnvironmentGuard::assertProjectPath(
        $this->projectPath
    ))->toThrow(RuntimeException::class);
});

test('een project zonder composer bestand wordt geweigerd', function () {
    unlink($this->projectPath.'/composer.json');

    expect(fn () => TestEnvironmentGuard::assertProjectPath(
        $this->projectPath
    ))->toThrow(RuntimeException::class);
});

test('afwezige configuratiecaches worden geaccepteerd', function () {
    expect(fn () => TestEnvironmentGuard::assertNoConfigurationCache(
        $this->projectPath
    ))->not->toThrow(RuntimeException::class);
});

test('een aanwezige standaard configuratiecache wordt geweigerd', function () {
    mkdir($this->projectPath.'/bootstrap/cache', 0700, true);

    file_put_contents(
        $this->projectPath.'/bootstrap/cache/config.php',
        '<?php return [];'
    );

    expect(fn () => TestEnvironmentGuard::assertNoConfigurationCache(
        $this->projectPath
    ))->toThrow(RuntimeException::class);
});

test('een symbolische link naar een configuratiecache wordt geweigerd', function () {
    mkdir($this->projectPath.'/bootstrap/cache', 0700, true);

    $target = $this->projectPath.'/cache-target.php';

    file_put_contents($target, '<?php return [];');

    symlink(
        $target,
        $this->projectPath.'/bootstrap/cache/config.php'
    );

    expect(fn () => TestEnvironmentGuard::assertNoConfigurationCache(
        $this->projectPath
    ))->toThrow(RuntimeException::class);
});

test('een configuratiecache in de alternatieve Laravel map wordt geweigerd', function () {
    mkdir($this->projectPath.'/.laravel/cache', 0700, true);

    file_put_contents(
        $this->projectPath.'/.laravel/cache/config.php',
        '<?php return [];'
    );

    expect(fn () => TestEnvironmentGuard::assertNoConfigurationCache(
        $this->projectPath
    ))->toThrow(RuntimeException::class);
});

test('alle verplichte testomgevingsvariabelen zijn correct ingesteld', function () {
    expect(fn () => TestEnvironmentGuard::assertRequiredEnvironment())
        ->not->toThrow(RuntimeException::class);
});

test('een geldige omgevingsvariabele wordt geaccepteerd', function () {
    $name = 'POSTZEGELS_GUARD_VALID_'.bin2hex(random_bytes(8));

    putenv($name.'=testing');

    try {
        expect(fn () => TestEnvironmentGuard::assertEnvironmentValue(
            $name,
            'testing'
        ))->not->toThrow(RuntimeException::class);
    } finally {
        putenv($name);
    }
});

test('een ontbrekende omgevingsvariabele wordt geweigerd', function () {
    $name = 'POSTZEGELS_GUARD_MISSING_'.bin2hex(random_bytes(8));

    putenv($name);
    unset($_ENV[$name], $_SERVER[$name]);

    expect(fn () => TestEnvironmentGuard::assertEnvironmentValue(
        $name,
        'testing'
    ))->toThrow(RuntimeException::class);
});

test('een afwijkende omgevingsvariabele wordt geweigerd', function () {
    $name = 'POSTZEGELS_GUARD_INVALID_'.bin2hex(random_bytes(8));

    putenv($name.'=production');

    try {
        expect(fn () => TestEnvironmentGuard::assertEnvironmentValue(
            $name,
            'testing'
        ))->toThrow(RuntimeException::class);
    } finally {
        putenv($name);
    }
});

test('tegenstrijdige omgevingsbronnen worden geweigerd', function () {
    $name = 'POSTZEGELS_GUARD_CONFLICT_'.bin2hex(random_bytes(8));

    putenv($name.'=testing');
    $_ENV[$name] = 'production';

    try {
        expect(fn () => TestEnvironmentGuard::assertEnvironmentValue(
            $name,
            'testing'
        ))->toThrow(RuntimeException::class);
    } finally {
        putenv($name);
        unset($_ENV[$name]);
    }
});

test('een ongeldig gegevenstype in de omgevingsvariabelen wordt geweigerd', function () {
    $name = 'POSTZEGELS_GUARD_TYPE_'.bin2hex(random_bytes(8));

    $_ENV[$name] = ['testing'];

    try {
        expect(fn () => TestEnvironmentGuard::assertEnvironmentValue(
            $name,
            'testing'
        ))->toThrow(RuntimeException::class);
    } finally {
        unset($_ENV[$name]);
    }
});

test('mariadb tests zijn standaard uitgeschakeld', function () {
    $name = 'RUN_MARIADB_TESTS';

    putenv($name);
    unset($_ENV[$name], $_SERVER[$name]);

    expect(TestEnvironmentGuard::mariaDbTestsEnabled())
        ->toBeFalse();
});

test('mariadb tests zijn uitgeschakeld bij waarde nul', function () {
    putenv('RUN_MARIADB_TESTS=0');

    try {
        expect(TestEnvironmentGuard::mariaDbTestsEnabled())
            ->toBeFalse();
    } finally {
        putenv('RUN_MARIADB_TESTS');
    }
});

test('mariadb tests zijn uitgeschakeld bij een lege waarde', function () {
    putenv('RUN_MARIADB_TESTS=');

    try {
        expect(TestEnvironmentGuard::mariaDbTestsEnabled())
            ->toBeFalse();
    } finally {
        putenv('RUN_MARIADB_TESTS');
    }
});

test('mariadb tests worden uitsluitend expliciet ingeschakeld', function () {
    putenv('RUN_MARIADB_TESTS=1');

    try {
        expect(TestEnvironmentGuard::mariaDbTestsEnabled())
            ->toBeTrue();
    } finally {
        putenv('RUN_MARIADB_TESTS');
    }
});

test('ongeldige mariadb testinstellingen worden geweigerd', function (
    string $value
) {
    putenv('RUN_MARIADB_TESTS='.$value);

    try {
        expect(fn () => TestEnvironmentGuard::mariaDbTestsEnabled())
            ->toThrow(RuntimeException::class);
    } finally {
        putenv('RUN_MARIADB_TESTS');
    }
})->with([
    'true',
    'false',
    'yes',
    '2',
    'on',
    'TRUE',
]);

test('tegenstrijdige mariadb testinstellingen worden geweigerd', function () {
    putenv('RUN_MARIADB_TESTS=1');
    $_ENV['RUN_MARIADB_TESTS'] = '0';

    try {
        expect(fn () => TestEnvironmentGuard::mariaDbTestsEnabled())
            ->toThrow(RuntimeException::class);
    } finally {
        putenv('RUN_MARIADB_TESTS');
        unset($_ENV['RUN_MARIADB_TESTS']);
    }
});
