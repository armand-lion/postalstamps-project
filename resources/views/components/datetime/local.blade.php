@props([
    'value' => null,
    'format' => 'd-m-Y H:i:s',
    'placeholder' => '—',
])

@if ($value === null)
    {{ $placeholder }}
@else
    @php
        $user = auth()->user();

        $timezoneService = app(\App\Services\UserTimezoneService::class);

        $localDateTime = $timezoneService->toLocal($value, $user);

        $utcDateTime = \Carbon\CarbonImmutable::instance($value)->utc();

        $timezoneLabel = $localDateTime->getTimezone()->getName();

        $utcOffset = $localDateTime->format('P');
    @endphp

    <time
        {{ $attributes->merge([
            'datetime' => $utcDateTime->format('Y-m-d\TH:i:s.u\Z'),
            'title' => $timezoneLabel . ' (UTC' . $utcOffset . ')',
        ]) }}>{{ $localDateTime->format($format) }}</time>
@endif
