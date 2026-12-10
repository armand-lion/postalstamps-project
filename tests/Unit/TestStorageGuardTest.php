<?php

use Symfony\Component\Process\Process;
use Tests\Support\TestStorageGuard;

beforeEach(function () {
    $this->guard = new TestStorageGuard;

    $this->storageRoot = $this->guard->createIsolatedStorage();
});

afterEach(function () {
    if (isset($this->guard)) {
        $this->guard->cleanup();
    }
});

test('tijdelijke testopslag wordt succesvol aangemaakt', function () {
    expect(is_dir($this->storageRoot))
        ->toBeTrue()
        ->and(basename($this->storageRoot))
        ->toMatch('/^postzegels-tests-[a-f0-9]{32}$/');
});

test('tijdelijke testopslag heeft toegangsrechten 0700', function () {
    expect(fileperms($this->storageRoot) & 0777)
        ->toBe(0700);
});

test('alle verplichte opslagmappen worden aangemaakt', function () {
    $directories = [
        'app',
        'app/private',
        'app/private/personal-images',
        'app/private/catalog-edition-imports',
        'app/private/timestamp-correction',
        'app/public',
        'framework',
        'framework/cache',
        'framework/cache/data',
        'framework/cache/laravel-excel',
        'framework/sessions',
        'framework/testing',
        'framework/testing/disks',
        'framework/views',
        'logs',
        'tmp',
    ];

    foreach ($directories as $directory) {
        expect(is_dir($this->storageRoot.'/'.$directory))
            ->toBeTrue();
    }
});

test('de opslaghoofdmap kan worden opgevraagd', function () {
    expect($this->guard->storageRoot())
        ->toBe($this->storageRoot);
});

test('een tweede initialisatie wordt geweigerd', function () {
    expect(fn () => $this->guard->createIsolatedStorage())
        ->toThrow(RuntimeException::class);
});

test('een relatief opslagpad wordt correct samengesteld', function () {
    expect($this->guard->path('app/private/test.jpg'))
        ->toBe($this->storageRoot.'/app/private/test.jpg');
});

test('een leeg opslagpad wordt geweigerd', function () {
    expect(fn () => $this->guard->path(''))
        ->toThrow(RuntimeException::class);
});

test('een absoluut opslagpad wordt geweigerd', function () {
    expect(fn () => $this->guard->path('/tmp/test.jpg'))
        ->toThrow(RuntimeException::class);
});

test('directory traversal wordt geweigerd', function (
    string $path
) {
    expect(fn () => $this->guard->path($path))
        ->toThrow(RuntimeException::class);
})->with([
    '../test.jpg',
    'app/../test.jpg',
    'app/../../etc/passwd',
    'app//test.jpg',
    'app/./test.jpg',
    'app/',
]);

test('backslashes in opslagpaden worden geweigerd', function () {
    expect(fn () => $this->guard->path('app\\test.jpg'))
        ->toThrow(RuntimeException::class);
});

test('controlekarakters in opslagpaden worden geweigerd', function () {
    expect(fn () => $this->guard->path("app/test\0.jpg"))
        ->toThrow(RuntimeException::class);
});

test('een pad buiten de tijdelijke opslag wordt geweigerd', function () {
    expect(fn () => $this->guard->assertPathWithinStorage(
        '/tmp/ander-bestand.txt'
    ))->toThrow(RuntimeException::class);
});

test('de tijdelijke opslaghoofdmap wordt als geldig pad geaccepteerd', function () {
    expect(fn () => $this->guard->assertPathWithinStorage(
        $this->storageRoot
    ))->not->toThrow(RuntimeException::class);
});

test('een tijdelijke submap kan worden aangemaakt', function () {
    $directory = $this->guard->createDirectory(
        'app/private/test'
    );

    expect($directory)
        ->toBe($this->storageRoot.'/app/private/test')
        ->and(is_dir($directory))
        ->toBeTrue();
});

test('een bestaande tijdelijke submap kan opnieuw worden gebruikt', function () {
    $first = $this->guard->createDirectory('app/private/test');
    $second = $this->guard->createDirectory('app/private/test');

    expect($second)->toBe($first);
});

test('een opslagpad na opruiming wordt geweigerd', function () {
    $this->guard->cleanup();

    expect(fn () => $this->guard->storageRoot())
        ->toThrow(RuntimeException::class);
});

test('de tijdelijke opslag wordt volledig opgeruimd', function () {
    $root = $this->storageRoot;

    $file = $this->guard->path('tmp/test.txt');

    file_put_contents($file, 'test');

    expect(chmod($file, 0600))->toBeTrue();

    $this->guard->cleanup();

    expect(file_exists($root))->toBeFalse();
});

test('symbolische links binnen de tijdelijke opslag worden geweigerd', function () {
    $target = sys_get_temp_dir()
        .'/postzegels-outside-'.bin2hex(random_bytes(8));

    $link = $this->guard->path('tmp/external-link');

    file_put_contents($target, 'extern testbestand');
    chmod($target, 0600);

    try {
        expect(symlink($target, $link))->toBeTrue();

        expect(fn () => $this->guard->assertPathWithinStorage(
            $link
        ))->toThrow(RuntimeException::class);
    } finally {
        if (is_link($link)) {
            unlink($link);
        }

        if (is_file($target)) {
            unlink($target);
        }
    }
});

test('hardlinks binnen de tijdelijke opslag worden geweigerd', function () {
    $target = sys_get_temp_dir()
        .'/postzegels-hardlink-'.bin2hex(random_bytes(8));

    $hardlink = $this->guard->path('tmp/external-hardlink');

    file_put_contents($target, 'extern testbestand');
    chmod($target, 0600);

    try {
        expect(link($target, $hardlink))->toBeTrue();

        expect(fn () => $this->guard->assertPathWithinStorage(
            $hardlink
        ))->toThrow(RuntimeException::class);
    } finally {
        if (is_file($hardlink)) {
            unlink($hardlink);
        }

        if (is_file($target)) {
            unlink($target);
        }
    }
});

test('een gewijzigde opslagidentiteit wordt geweigerd', function () {
    $root = $this->storageRoot;

    $backup = dirname($root)
        .'/postzegels-backup-'.bin2hex(random_bytes(8));

    expect(rename($root, $backup))->toBeTrue();

    try {
        expect(mkdir($root, 0700))->toBeTrue();

        expect(fn () => $this->guard->storageRoot())
            ->toThrow(RuntimeException::class);
    } finally {
        if (is_dir($root)) {
            rmdir($root);
        }

        if (is_dir($backup)) {
            rename($backup, $root);
        }
    }
});

test('gewijzigde toegangsrechten van de opslagmap worden geweigerd', function () {
    $root = $this->storageRoot;

    expect(chmod($root, 0755))->toBeTrue();

    try {
        expect(fn () => $this->guard->storageRoot())
            ->toThrow(RuntimeException::class);
    } finally {
        chmod($root, 0700);
    }
});

test('de tijdelijke opslag wordt automatisch opgeruimd bij beëindiging van het proces', function () {
    $projectRoot = dirname(__DIR__, 2);

    $script = <<<'PHP'
require getcwd().'/vendor/autoload.php';

$guard = new Tests\Support\TestStorageGuard;

$guard->registerShutdownCleanup();

echo $guard->createIsolatedStorage();
PHP;

    $process = new Process(
        [PHP_BINARY, '-r', $script],
        $projectRoot
    );

    $process->setTimeout(10);

    $process->mustRun();

    $storageRoot = trim($process->getOutput());

    expect($storageRoot)
        ->toMatch('/^'.preg_quote(sys_get_temp_dir(), '/').'\/postzegels-tests-[a-f0-9]{32}$/')
        ->and(file_exists($storageRoot))
        ->toBeFalse();
});
