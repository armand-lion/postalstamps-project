<?php

use App\Services\TimestampInventoryService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (getenv('RUN_MARIADB_TESTS') !== '1') {
        $this->markTestSkipped(
            'MariaDB-integratietests zijn niet geactiveerd.'
        );
    }

    $config = config('database.connections.mysql');

    $config['database'] = 'postzegels_timestamp_test';
    $config['url'] = null;

    config([
        'database.connections.timestamp_test' => $config,
    ]);

    DB::purge('timestamp_test');

    $database = DB::connection('timestamp_test')
        ->selectOne('SELECT DATABASE() AS name')
        ->name;

    if ($database !== 'postzegels_timestamp_test') {
        throw new RuntimeException(
            'Onveilige databaseverbinding voor MariaDB-integratietests.'
        );
    }

    Schema::connection('timestamp_test')
        ->create('timestamp_inventory_fixture', function (Blueprint $table) {
            $table->engine = 'InnoDB';

            $table->id();
            $table->timestamps();
        });

    config([
        'timestamp-correction.allowed_tables' => [
            'test' => ['timestamp_inventory_fixture'],
        ],
    ]);
});

afterEach(function () {
    try {
        if (
            getenv('RUN_MARIADB_TESTS') === '1'
            && config('database.connections.timestamp_test.database')
                === 'postzegels_timestamp_test'
        ) {
            $connection = DB::connection('timestamp_test');

            if (
                $connection->selectOne('SELECT DATABASE() AS name')->name
                === 'postzegels_timestamp_test'
            ) {
                Schema::connection('timestamp_test')
                    ->dropIfExists('timestamp_inventory_fixture');
            }
        }
    } finally {
        DB::purge('timestamp_test');
    }
});

test('MariaDB-integratietests zijn expliciet geactiveerd', function () {
    expect(getenv('RUN_MARIADB_TESTS'))->toBe('1');
});

test('MariaDB-testverbinding gebruikt uitsluitend de testdatabase', function () {
    $connection = DB::connection('timestamp_test');

    expect($connection->getDatabaseName())
        ->toBe('postzegels_timestamp_test');

    expect($connection->selectOne('SELECT DATABASE() AS name')->name)
        ->toBe('postzegels_timestamp_test');

    expect(DB::getDefaultConnection())->toBe('sqlite');

    expect(DB::connection('sqlite')->getDatabaseName())
        ->toBe(':memory:');
});

test('de inventarisatieservice valideert de MariaDB-testtabel', function () {
    $service = new TimestampInventoryService;

    $result = $service->withUtcSession(
        'timestamp_test',
        fn ($name) => $service->validateSchema($name)
    );

    expect($result['database'])
        ->toBe('postzegels_timestamp_test');

    expect($result['table_count'])->toBe(1);

    expect($result['tables']['timestamp_inventory_fixture'])
        ->toBe([
            'primary_keys' => ['id'],
            'timestamp_columns' => [
                'created_at',
                'updated_at',
            ],
        ]);
});

test('de inventarisatie verwerkt gevulde en lege timestampwaarden', function () {
    DB::connection('timestamp_test')
        ->table('timestamp_inventory_fixture')
        ->insert([
            'id' => 1,
            'created_at' => '2026-01-15 12:00:00',
            'updated_at' => null,
        ]);

    $service = new TimestampInventoryService;

    $items = [];

    $count = $service->inventory(
        'timestamp_test',
        function ($item) use (&$items) {
            $items[] = $item;
        }
    );

    expect($count)->toBe(2);

    expect($items[0]->connectionName)->toBe('timestamp_test')
        ->and($items[0]->databaseName)->toBe('postzegels_timestamp_test')
        ->and($items[0]->recordKey)->toBe(['id' => '1'])
        ->and($items[0]->columnName)->toBe('created_at')
        ->and($items[0]->originalUtc)->not->toBeNull()
        ->and($items[0]->originalUnixTimestamp)->toBeInt();

    expect($items[1]->columnName)->toBe('updated_at')
        ->and($items[1]->originalUtc)->toBeNull()
        ->and($items[1]->originalUnixTimestamp)->toBeNull();
});

test('de inventarisatie leest exacte UTC-waarden en Unix-timestamps uit', function () {
    $service = new TimestampInventoryService;

    $service->setUtcSession('timestamp_test');

    DB::connection('timestamp_test')
        ->table('timestamp_inventory_fixture')
        ->insert([
            'id' => 1,
            'created_at' => '2026-01-15 12:00:00',
            'updated_at' => '2026-07-15 12:00:00',
        ]);

    $items = [];

    $service->inventory('timestamp_test', function ($item) use (&$items) {
        $items[] = $item;
    });

    expect($items[0]->originalUtc)
        ->toBe('2026-01-15 12:00:00')
        ->and($items[0]->originalUnixTimestamp)
        ->toBe(strtotime('2026-01-15 12:00:00 UTC'));

    expect($items[1]->originalUtc)
        ->toBe('2026-07-15 12:00:00')
        ->and($items[1]->originalUnixTimestamp)
        ->toBe(strtotime('2026-07-15 12:00:00 UTC'));
});

test('de inventarisatie verwerkt grote record IDs zonder precisieverlies', function () {
    $ids = [
        '1',
        '9223372036854775807',
        '9223372036854775808',
        '18446744073709551614',
        '18446744073709551615',
    ];

    foreach ($ids as $id) {
        DB::connection('timestamp_test')
            ->table('timestamp_inventory_fixture')
            ->insert(['id' => $id]);
    }

    $service = new TimestampInventoryService;

    foreach ([1, 2, 500] as $chunkSize) {
        config(['timestamp-correction.chunk_size' => $chunkSize]);

        $foundIds = [];

        $count = $service->inventory(
            'timestamp_test',
            function ($item) use (&$foundIds) {
                if ($item->columnName === 'created_at') {
                    $foundIds[] = $item->recordKey['id'];
                }
            }
        );

        expect($count)->toBe(10)
            ->and($foundIds)->toBe($ids);
    }
});

test('de inventarisatie weigert een tabel met een ontbrekende timestampkolom', function () {
    Schema::connection('timestamp_test')
        ->table('timestamp_inventory_fixture', function (Blueprint $table) {
            $table->dropColumn('updated_at');
        });

    $service = new TimestampInventoryService;

    expect(fn () => $service->inventory(
        'timestamp_test',
        fn ($item) => null
    ))->toThrow(RuntimeException::class, 'Databaseschemavalidatie mislukt');
});

test('de inventarisatie weigert een onjuist timestampkolomtype', function () {
    Schema::connection('timestamp_test')
        ->table('timestamp_inventory_fixture', function (Blueprint $table) {
            $table->dateTime('updated_at')->nullable()->change();
        });

    $service = new TimestampInventoryService;

    expect(fn () => $service->inventory(
        'timestamp_test',
        fn ($item) => null
    ))->toThrow(RuntimeException::class, 'Databaseschemavalidatie mislukt');
});

test('de inventarisatie weigert een tabel zonder InnoDB storage engine', function () {
    DB::connection('timestamp_test')
        ->statement(
            'ALTER TABLE timestamp_inventory_fixture ENGINE=MyISAM'
        );

    $service = new TimestampInventoryService;

    expect(fn () => $service->inventory(
        'timestamp_test',
        fn ($item) => null
    ))->toThrow(RuntimeException::class, 'Databaseschemavalidatie mislukt');
});

test('de inventarisatie weigert een tabel zonder primaire sleutel', function () {
    DB::connection('timestamp_test')
        ->statement(
            'ALTER TABLE timestamp_inventory_fixture
             MODIFY id BIGINT UNSIGNED NOT NULL,
             DROP PRIMARY KEY'
        );

    $service = new TimestampInventoryService;

    expect(fn () => $service->inventory(
        'timestamp_test',
        fn ($item) => null
    ))->toThrow(RuntimeException::class, 'Databaseschemavalidatie mislukt');
});

test('de tijdelijke UTC-sessie verandert de oorspronkelijke databasesessie niet', function () {
    $service = new TimestampInventoryService;

    $originalTimezone = $service->getSessionTimezone('timestamp_test');

    $service->withUtcSession(
        'timestamp_test',
        function ($name) use ($service, $originalTimezone) {
            expect($name)->not->toBe('timestamp_test');

            expect($service->getSessionTimezone($name))
                ->toBe('+00:00');

            expect($service->getSessionTimezone('timestamp_test'))
                ->toBe($originalTimezone);

            expect(DB::connection($name)->transactionLevel())
                ->toBe(1);

            expect(DB::connection('timestamp_test')->transactionLevel())
                ->toBe(0);
        }
    );

    expect($service->getSessionTimezone('timestamp_test'))
        ->toBe($originalTimezone);
});

test('de tijdelijke UTC-sessie wordt na een uitzondering volledig opgeruimd', function () {
    $service = new TimestampInventoryService;

    $originalTimezone = $service->getSessionTimezone('timestamp_test');

    $temporaryName = null;

    expect(function () use ($service, &$temporaryName) {
        $service->withUtcSession(
            'timestamp_test',
            function ($name) use (&$temporaryName) {
                $temporaryName = $name;

                throw new RuntimeException('Gesimuleerde inventarisatiefout');
            }
        );
    })->toThrow(RuntimeException::class, 'Gesimuleerde inventarisatiefout');

    expect($temporaryName)->not->toBeNull();

    expect(DB::getConnections())
        ->not->toHaveKey($temporaryName);

    expect($service->getSessionTimezone('timestamp_test'))
        ->toBe($originalTimezone);

    expect(DB::connection('timestamp_test')->transactionLevel())
        ->toBe(0);
});

test('de tijdelijke UTC-sessie weigert schrijfbewerkingen', function () {
    $service = new TimestampInventoryService;

    expect(fn () => $service->withUtcSession(
        'timestamp_test',
        function ($name) {
            DB::connection($name)
                ->table('timestamp_inventory_fixture')
                ->where('id', 1)
                ->update(['updated_at' => null]);
        }
    ))->toThrow(QueryException::class);

    expect(DB::connection('timestamp_test')->transactionLevel())
        ->toBe(0);
});

test('de inventarisatie detecteert een gewijzigde sessietijdzone', function () {
    $service = new TimestampInventoryService;

    expect(fn () => $service->withUtcSession(
        'timestamp_test',
        function ($name) {
            DB::connection($name)
                ->statement("SET SESSION time_zone = '+01:00'");
        }
    ))->toThrow(RuntimeException::class);
});

test('de tijdelijke UTC-sessie staat automatisch opnieuw verbinden niet toe', function () {
    $service = new TimestampInventoryService;

    expect(fn () => $service->withUtcSession(
        'timestamp_test',
        function ($name) {
            DB::disconnect($name);

            DB::connection($name)->selectOne('SELECT 1');
        }
    ))->toThrow(RuntimeException::class);

    expect(DB::connection('timestamp_test')->transactionLevel())
        ->toBe(0);
});

test('de inventarisatie wordt afgebroken bij werkelijk verbindingsverlies', function () {
    $service = new TimestampInventoryService;

    $temporaryName = null;

    expect(function () use ($service, &$temporaryName) {
        $service->withUtcSession(
            'timestamp_test',
            function ($name) use (&$temporaryName) {
                $temporaryName = $name;

                $connectionId = (int) DB::connection($name)
                    ->selectOne('SELECT CONNECTION_ID() AS id')
                    ->id;

                DB::connection('timestamp_test')
                    ->statement('KILL CONNECTION '.$connectionId);

                DB::connection($name)->selectOne('SELECT 1');
            }
        );
    })->toThrow(QueryException::class);

    expect($temporaryName)->not->toBeNull();

    expect(DB::getConnections())
        ->not->toHaveKey($temporaryName);

    expect(DB::connection('timestamp_test')->transactionLevel())
        ->toBe(0);
});
