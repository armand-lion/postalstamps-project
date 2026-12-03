<?php

use App\Enums\TimestampCorrectionBatchStatus;

test('de correctiebatchstatussen bevatten alle vastgelegde waarden', function () {
    expect(array_column(TimestampCorrectionBatchStatus::cases(), 'value'))
        ->toBe([
            'pending',
            'approved',
            'cancelled',
            'executing',
            'applied',
            'failed',
            'reverting',
            'reverted',
        ]);
});

test('een correctiebatch heeft uitsluitend toegestane statusovergangen', function (
    TimestampCorrectionBatchStatus $status,
    array $allowedTransitions,
) {
    expect($status->allowedTransitions())
        ->toBe($allowedTransitions);

    foreach (TimestampCorrectionBatchStatus::cases() as $target) {
        expect($status->canTransitionTo($target))
            ->toBe(in_array($target, $allowedTransitions, true));
    }
})->with([
    'pending' => [
        TimestampCorrectionBatchStatus::Pending,
        [
            TimestampCorrectionBatchStatus::Approved,
            TimestampCorrectionBatchStatus::Cancelled,
        ],
    ],
    'approved' => [
        TimestampCorrectionBatchStatus::Approved,
        [
            TimestampCorrectionBatchStatus::Executing,
            TimestampCorrectionBatchStatus::Cancelled,
        ],
    ],
    'cancelled' => [
        TimestampCorrectionBatchStatus::Cancelled,
        [],
    ],
    'executing' => [
        TimestampCorrectionBatchStatus::Executing,
        [
            TimestampCorrectionBatchStatus::Applied,
            TimestampCorrectionBatchStatus::Failed,
        ],
    ],
    'applied' => [
        TimestampCorrectionBatchStatus::Applied,
        [
            TimestampCorrectionBatchStatus::Reverting,
        ],
    ],
    'failed' => [
        TimestampCorrectionBatchStatus::Failed,
        [],
    ],
    'reverting' => [
        TimestampCorrectionBatchStatus::Reverting,
        [
            TimestampCorrectionBatchStatus::Applied,
            TimestampCorrectionBatchStatus::Reverted,
        ],
    ],
    'reverted' => [
        TimestampCorrectionBatchStatus::Reverted,
        [],
    ],
]);

test('uitsluitend definitieve batchstatussen zijn terminaal', function () {
    $terminalStatuses = [
        TimestampCorrectionBatchStatus::Cancelled,
        TimestampCorrectionBatchStatus::Failed,
        TimestampCorrectionBatchStatus::Reverted,
    ];

    foreach (TimestampCorrectionBatchStatus::cases() as $status) {
        expect($status->isTerminal())
            ->toBe(in_array($status, $terminalStatuses, true));
    }
});
