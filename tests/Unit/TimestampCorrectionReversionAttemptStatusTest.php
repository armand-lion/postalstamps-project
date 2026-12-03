<?php

use App\Enums\TimestampCorrectionReversionAttemptStatus as Status;
use App\Models\TimestampCorrectionReversionAttempt;

test('een herstelpoging bevat de verwachte statussen', function () {
    expect(array_column(Status::cases(), 'value'))
        ->toBe([
            'pending',
            'executing',
            'completed',
            'failed',
        ]);
});

test('een herstelpoging heeft uitsluitend toegestane statusovergangen', function (
    Status $status,
    array $allowedTransitions,
) {
    expect($status->allowedTransitions())
        ->toBe($allowedTransitions);

    foreach (Status::cases() as $target) {
        expect($status->canTransitionTo($target))
            ->toBe(in_array($target, $allowedTransitions, true));
    }
})->with([
    'pending' => [
        Status::Pending,
        [Status::Executing],
    ],
    'executing' => [
        Status::Executing,
        [Status::Completed, Status::Failed],
    ],
    'completed' => [
        Status::Completed,
        [],
    ],
    'failed' => [
        Status::Failed,
        [],
    ],
]);

test('uitsluitend afgesloten herstelpogingen hebben een terminale status', function (
    Status $status,
    bool $terminal,
) {
    expect($status->isTerminal())->toBe($terminal);
})->with([
    'pending' => [Status::Pending, false],
    'executing' => [Status::Executing, false],
    'completed' => [Status::Completed, true],
    'failed' => [Status::Failed, true],
]);

test('een nieuwe herstelpoging heeft standaard de status pending', function () {
    $attempt = new TimestampCorrectionReversionAttempt;

    expect($attempt->status)
        ->toBe(Status::Pending)
        ->and($attempt->getAttributes()['status'])
        ->toBe('pending');
});

test('de status van een herstelpoging wordt correct gecast', function (
    Status $status,
) {
    $attempt = new TimestampCorrectionReversionAttempt([
        'status' => $status,
    ]);

    expect($attempt->status)
        ->toBe($status)
        ->and($attempt->getAttributes()['status'])
        ->toBe($status->value);
})->with(Status::cases());
