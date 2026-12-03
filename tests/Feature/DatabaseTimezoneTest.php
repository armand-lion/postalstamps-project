<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

test('de applicatie gebruikt UTC als technische tijdzone', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC')
        ->and(now()->getTimezone()->getName())->toBe('UTC');
});

test('mysql en mariadb ondersteunen dezelfde configureerbare tijdzone', function () {
    $mysql = config('database.connections.mysql');
    $mariadb = config('database.connections.mariadb');

    expect($mysql)->toHaveKey('timezone')
        ->and($mariadb)->toHaveKey('timezone')
        ->and($mysql['timezone'])->toBe($mariadb['timezone'])
        ->and($mysql['timezone'])->toBe(env('DB_TIMEZONE'));
});

test('de databaseconnector activeert de ingestelde UTC sessietijdzone', function (
    string $driver
) {
    if (getenv('RUN_MARIADB_TESTS') !== '1') {
        $this->markTestSkipped(
            'MariaDB-integratietests zijn niet geactiveerd.'
        );
    }

    $config = config("database.connections.{$driver}");

    $config['database'] = 'postzegels_timestamp_test';
    $config['url'] = null;
    $config['timezone'] = '+00:00';

    config([
        'database.connections.timezone_test' => $config,
    ]);

    DB::purge('timezone_test');

    try {
        $connection = DB::connection('timezone_test');

        $result = $connection->selectOne(
            'SELECT DATABASE() AS database_name,
                    @@session.time_zone AS session_timezone,
                    NOW() AS session_now,
                    UTC_TIMESTAMP() AS utc_now'
        );

        expect($result->database_name)
            ->toBe('postzegels_timestamp_test')
            ->and($result->session_timezone)
            ->toBe('+00:00')
            ->and($result->session_now)
            ->toBe($result->utc_now);
    } finally {
        DB::purge('timezone_test');
    }
})->with(['mysql', 'mariadb']);

test('laravel timestamps worden zonder tijdzoneverschuiving opgeslagen', function () {
    if (getenv('RUN_MARIADB_TESTS') !== '1') {
        $this->markTestSkipped(
            'MariaDB-integratietests zijn niet geactiveerd.'
        );
    }

    $config = config('database.connections.mysql');

    $config['database'] = 'postzegels_timestamp_test';
    $config['url'] = null;
    $config['timezone'] = '+00:00';

    config([
        'database.connections.timezone_test' => $config,
    ]);

    DB::purge('timezone_test');

    try {
        $connection = DB::connection('timezone_test');

        if (
            $connection->selectOne('SELECT DATABASE() AS name')->name
            !== 'postzegels_timestamp_test'
        ) {
            throw new RuntimeException(
                'Onveilige databaseverbinding voor tijdzonetests.'
            );
        }

        $connection->statement(
            'CREATE TEMPORARY TABLE utc_write_check (
                laravel_time TIMESTAMP NULL,
                database_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
        );

        foreach ([
            '2026-01-15 12:00:00',
            '2026-07-15 12:00:00',
        ] as $timestamp) {
            $expected = Carbon::parse(
                $timestamp,
                'UTC'
            );

            $connection->table('utc_write_check')->insert([
                'laravel_time' => $expected->format('Y-m-d H:i:s'),
            ]);
        }

        $results = $connection->select(
            'SELECT laravel_time,
                    UNIX_TIMESTAMP(laravel_time) AS laravel_unix
             FROM utc_write_check
             ORDER BY laravel_time'
        );

        expect($results)->toHaveCount(2);

        foreach ($results as $result) {
            $expected = Carbon::parse(
                $result->laravel_time,
                'UTC'
            );

            expect((int) $result->laravel_unix)
                ->toBe($expected->timestamp);
        }

        expect($results[0]->laravel_time)
            ->toBe('2026-01-15 12:00:00')
            ->and($results[1]->laravel_time)
            ->toBe('2026-07-15 12:00:00');

        $connection->statement(
            'DROP TEMPORARY TABLE utc_write_check'
        );
    } finally {
        DB::purge('timezone_test');
    }
});
