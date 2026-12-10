<?php

dataset('personal calendar timezones', [
    'Amsterdam wintertijd' => [
        'Europe/Amsterdam',
        '2026-01-15 23:30:00',
        '2026-01-16',
    ],
    'Amsterdam zomertijd' => [
        'Europe/Amsterdam',
        '2026-07-15 22:30:00',
        '2026-07-16',
    ],
    'Amsterdam vóór lokale middernacht' => [
        'Europe/Amsterdam',
        '2026-07-15 21:59:59',
        '2026-07-15',
    ],
    'Amsterdam exact lokale middernacht' => [
        'Europe/Amsterdam',
        '2026-07-15 22:00:00',
        '2026-07-16',
    ],
    'Amsterdam volgende maand wintertijd' => [
        'Europe/Amsterdam',
        '2026-01-31 23:30:00',
        '2026-02-01',
    ],
    'Amsterdam volgende maand zomertijd' => [
        'Europe/Amsterdam',
        '2026-06-30 22:30:00',
        '2026-07-01',
    ],
    'Amsterdam volgend kalenderjaar' => [
        'Europe/Amsterdam',
        '2026-12-31 23:30:00',
        '2027-01-01',
    ],
    'New York wintertijd' => [
        'America/New_York',
        '2026-01-15 02:00:00',
        '2026-01-14',
    ],
    'New York zomertijd' => [
        'America/New_York',
        '2026-07-15 03:30:00',
        '2026-07-14',
    ],
    'New York vorige maand' => [
        'America/New_York',
        '2026-08-01 02:00:00',
        '2026-07-31',
    ],
    'New York vorig kalenderjaar' => [
        'America/New_York',
        '2027-01-01 02:00:00',
        '2026-12-31',
    ],
    'New York exact lokale middernacht' => [
        'America/New_York',
        '2026-07-15 04:00:00',
        '2026-07-15',
    ],
    'Tokyo volgende kalenderdag' => [
        'Asia/Tokyo',
        '2026-12-04 18:00:00',
        '2026-12-05',
    ],
    'Tokyo volgend kalenderjaar' => [
        'Asia/Tokyo',
        '2026-12-31 18:00:00',
        '2027-01-01',
    ],
    'Kathmandu afwijkende UTC-offset' => [
        'Asia/Kathmandu',
        '2026-06-30 18:30:00',
        '2026-07-01',
    ],
    'Adelaide halve UTC-offset' => [
        'Australia/Adelaide',
        '2026-06-30 15:00:00',
        '2026-07-01',
    ],
    'Honolulu vorige kalenderdag' => [
        'Pacific/Honolulu',
        '2026-07-01 05:00:00',
        '2026-06-30',
    ],
    'Kiritimati maximale positieve offset' => [
        'Pacific/Kiritimati',
        '2026-12-31 12:00:00',
        '2027-01-01',
    ],
    'UTC vóór jaarovergang' => [
        'UTC',
        '2026-12-31 23:59:59',
        '2026-12-31',
    ],
    'UTC exact jaarovergang' => [
        'UTC',
        '2027-01-01 00:00:00',
        '2027-01-01',
    ],
    'schrikkeljaar naar 29 februari' => [
        'Europe/Amsterdam',
        '2028-02-28 23:30:00',
        '2028-02-29',
    ],
    'schrikkeljaar naar 1 maart' => [
        'Europe/Amsterdam',
        '2028-02-29 23:30:00',
        '2028-03-01',
    ],
    'geen schrikkeljaar naar 1 maart' => [
        'Europe/Amsterdam',
        '2027-02-28 23:30:00',
        '2027-03-01',
    ],
    'Amsterdam vóór overgang zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 00:59:59',
        '2026-03-29',
    ],
    'Amsterdam na overgang zomertijd' => [
        'Europe/Amsterdam',
        '2026-03-29 01:00:00',
        '2026-03-29',
    ],
    'Amsterdam eerste dubbelzinnige wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 00:30:00',
        '2026-10-25',
    ],
    'Amsterdam tweede dubbelzinnige wintertijd' => [
        'Europe/Amsterdam',
        '2026-10-25 01:30:00',
        '2026-10-25',
    ],
]);
