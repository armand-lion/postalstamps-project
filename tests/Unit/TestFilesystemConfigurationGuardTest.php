<?php

use Illuminate\Config\Repository as ConfigRepository;
use Monolog\Handler\NullHandler;
use Tests\Support\TestFilesystemConfigurationGuard;
use Tests\Support\TestStorageGuard;

beforeEach(function () {
    $this->storage = new TestStorageGuard;

    $this->storageRoot = $this->storage->createIsolatedStorage();

    $root = fn (string $path) => $this->storage->path($path);

    $logPath = $root('logs/laravel.log');

    $this->configuration = new ConfigRepository([
        'filesystems' => [
            'default' => 'local',
            'disks' => [
                'local' => [
                    'driver' => 'local',
                    'root' => $root('app/private'),
                ],
                'personal-images' => [
                    'driver' => 'local',
                    'root' => $root('app/private/personal-images'),
                ],
                'public' => [
                    'driver' => 'local',
                    'root' => $root('app/public'),
                ],
                's3' => [
                    'driver' => 's3',
                ],
            ],
            'links' => [],
        ],

        'timestamp-correction' => [
            'storage_path' => $root('app/private/timestamp-correction'),
        ],

        'cache' => [
            'stores' => [
                'file' => [
                    'path' => $root('framework/cache/data'),
                    'lock_path' => $root('framework/cache/data'),
                ],
            ],
        ],

        'session' => [
            'files' => $root('framework/sessions'),
        ],

        'view' => [
            'compiled' => $root('framework/views'),
        ],

        'excel' => [
            'temporary_files' => [
                'local_path' => $root('framework/cache/laravel-excel'),
                'remote_disk' => null,
                'remote_prefix' => null,
                'force_resync_remote' => null,
                'local_permissions' => [
                    'dir' => 0700,
                    'file' => 0600,
                ],
            ],
            'cache' => [
                'driver' => 'memory',
                'illuminate' => [
                    'store' => null,
                ],
            ],
        ],

        'logging' => [
            'default' => 'single',

            'deprecations' => [
                'channel' => 'null',
                'trace' => false,
            ],

            'channels' => [
                'single' => [
                    'driver' => 'single',
                    'path' => $logPath,
                    'level' => 'debug',
                    'replace_placeholders' => true,
                ],

                'daily' => [
                    'driver' => 'daily',
                    'path' => $logPath,
                    'level' => 'debug',
                    'max_files' => 14,
                    'replace_placeholders' => true,
                ],

                'stack' => [
                    'driver' => 'stack',
                    'channels' => ['single'],
                    'ignore_exceptions' => false,
                ],

                'null' => [
                    'driver' => 'monolog',
                    'handler' => NullHandler::class,
                ],

                'emergency' => [
                    'path' => $logPath,
                ],

                'slack' => [
                    'driver' => 'slack',
                ],
            ],
        ],
    ]);
});

afterEach(function () {
    if (isset($this->storage)) {
        $this->storage->cleanup();
    }
});

/*
|--------------------------------------------------------------------------
| Basistests
|--------------------------------------------------------------------------
*/

test('een volledig veilige testconfiguratie wordt geaccepteerd', function () {
    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->not->toThrow(RuntimeException::class);
});

test('een afwijkend standaardlogkanaal wordt geweigerd', function () {
    $this->configuration->set(
        'logging.default',
        'stack'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Filesystem disks
|--------------------------------------------------------------------------
*/

test('de standaard lokale opslagdisk wordt geaccepteerd', function () {
    TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    );

    expect($this->configuration->get('filesystems.default'))
        ->toBe('local');
});

test('een ontbrekende verplichte opslagdisk wordt geweigerd', function () {
    $disks = $this->configuration->get('filesystems.disks');

    unset($disks['public']);

    $this->configuration->set('filesystems.disks', $disks);

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een externe opslagdriver wordt uit de testconfiguratie verwijderd', function () {
    TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    );

    expect($this->configuration->get('filesystems.disks.s3'))
        ->toBeNull();
});

test('een afwijkende standaardopslagdisk wordt geweigerd', function () {
    $this->configuration->set('filesystems.default', 's3');

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een opslagdisk buiten de tijdelijke opslag wordt geweigerd', function () {
    $disks = $this->configuration->get('filesystems.disks');

    $disks['local']['root'] = '/tmp/unsafe-storage';

    $this->configuration->set('filesystems.disks', $disks);

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend persoonlijk afbeeldingspad wordt geweigerd', function () {
    $disks = $this->configuration->get('filesystems.disks');

    $disks['personal-images']['root'] = $this->storageRoot.'/app/public';

    $this->configuration->set('filesystems.disks', $disks);

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend publiek opslagpad wordt geweigerd', function () {
    $disks = $this->configuration->get('filesystems.disks');

    $disks['public']['root'] = '/var/www/public';

    $this->configuration->set('filesystems.disks', $disks);

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Aanvullende opslagpaden
|--------------------------------------------------------------------------
*/

test('een afwijkend timestamp-correctiepad wordt geweigerd', function () {
    $this->configuration->set(
        'timestamp-correction.storage_path',
        '/tmp/unsafe-timestamp'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend cachepad wordt geweigerd', function () {
    $this->configuration->set(
        'cache.stores.file.path',
        '/tmp/unsafe-cache'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend sessiepad wordt geweigerd', function () {
    $this->configuration->set(
        'session.files',
        '/tmp/unsafe-sessions'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend Blade compilatiepad wordt geweigerd', function () {
    $this->configuration->set(
        'view.compiled',
        '/tmp/unsafe-views'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Excel tijdelijke opslag
|--------------------------------------------------------------------------
*/

test('een afwijkend tijdelijk Excel-opslagpad wordt geweigerd', function () {
    $this->configuration->set(
        'excel.temporary_files.local_path',
        '/tmp/unsafe-excel'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('externe Excel-opslag wordt geweigerd', function () {
    $this->configuration->set(
        'excel.temporary_files.remote_disk',
        's3'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een externe Excel-opslagprefix wordt geweigerd', function () {
    $this->configuration->set(
        'excel.temporary_files.remote_prefix',
        'temporary-tests'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('externe Excel-synchronisatie wordt geweigerd', function () {
    $this->configuration->set(
        'excel.temporary_files.force_resync_remote',
        true
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('onveilige Excel-maprechten worden geweigerd', function () {
    $this->configuration->set(
        'excel.temporary_files.local_permissions.dir',
        0777
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('onveilige Excel-bestandsrechten worden geweigerd', function () {
    $this->configuration->set(
        'excel.temporary_files.local_permissions.file',
        0666
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('Excel-geheugencaching is verplicht', function () {
    $this->configuration->set(
        'excel.cache.driver',
        'illuminate'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkende Excel-cachestore wordt geweigerd', function () {
    $this->configuration->set(
        'excel.cache.illuminate.store',
        'database'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| Loggingbeveiliging
|--------------------------------------------------------------------------
*/

test('veilige lokale logging wordt geaccepteerd', function () {
    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->not->toThrow(RuntimeException::class);

    expect($this->configuration->get('logging.channels'))
        ->not->toHaveKey('slack');
});

test('een afwijkend logpad wordt geweigerd', function () {
    $this->configuration->set(
        'logging.channels.single.path',
        '/tmp/unsafe.log'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkende loggingdriver wordt geweigerd', function () {
    $this->configuration->set(
        'logging.channels.single.driver',
        'slack'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een ongeldig loggingniveau wordt geweigerd', function () {
    $this->configuration->set(
        'logging.channels.single.level',
        'invalid'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een onveilige dagelijkse logretentie wordt geweigerd', function () {
    $this->configuration->set(
        'logging.channels.daily.max_files',
        999
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkende loggingstack wordt geweigerd', function () {
    $this->configuration->set(
        'logging.channels.stack.channels',
        ['slack']
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend null-logkanaal wordt geweigerd', function () {
    $this->configuration->set(
        'logging.channels.null.handler',
        stdClass::class
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});

test('een afwijkend deprecation-logkanaal wordt geweigerd', function () {
    $this->configuration->set(
        'logging.deprecations.channel',
        'slack'
    );

    expect(fn () => TestFilesystemConfigurationGuard::assertSafeConfiguration(
        $this->configuration,
        $this->storage
    ))->toThrow(RuntimeException::class);
});
