<x-layouts::app :title="__('Details persoonlijke wijzigingsgeschiedenis')">

    @inject('presentationService', 'App\Services\PersonalCollectionHistoryPresentationService')

    <div class="flex flex-col gap-6 p-4 md:p-6">

        {{-- Paginakop --}}
        <div
            class="flex flex-col justify-between gap-4 rounded-lg border border-theme-accent-3 bg-brown-6 p-5 sm:flex-row sm:items-center">

            <div>

                <flux:heading size="xl">
                    {{ __('Details persoonlijke wijzigingsgeschiedenis') }}
                </flux:heading>

                <flux:text class="mt-2 text-zinc-700!">
                    {{ __('Bekijk de oorspronkelijke en gewijzigde waarden van deze bewerking.') }}
                </flux:text>

            </div>

            <flux:button :href="route('backend.personal-collection.history.index')" icon="arrow-left"
                class="border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                {{ __('Terug naar geschiedenis') }}
            </flux:button>

        </div>

        {{-- Batchgegevens --}}
        <div class="rounded-lg border border-theme-accent-3 bg-brown-6 p-5">

            <flux:heading size="lg">
                {{ __('Gegevens wijzigingsbatch') }}
            </flux:heading>

            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Datum en tijd') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        <x-datetime.local :value="$batch->created_at" format="d-m-Y H:i:s" />
                    </dd>
                </div>

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Bewerking') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        {{ $batch->operation->label() }}
                    </dd>
                </div>

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Omschrijving') }}
                    </dt>

                    <dd class="mt-1 break-words text-zinc-900">
                        {{ $batch->description ?? '—' }}
                    </dd>
                </div>

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Aantal exemplaren') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        {{ $batch->copy_count }}
                    </dd>
                </div>

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Aantal wijzigingen') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        {{ $batch->logs_count }}
                    </dd>
                </div>

            </dl>

        </div>

        {{-- Toelichting historische referenties --}}
        <div class="rounded-lg border border-theme-accent-3 bg-brown-5 p-4 text-sm text-zinc-900">
            {{ __('Bij referentiegegevens wordt, indien beschikbaar, de huidige naam naast het oorspronkelijk opgeslagen ID of de slug weergegeven.') }}
        </div>

        {{-- Afzonderlijke wijzigingen --}}
        <div class="flex flex-col gap-4">

            <div class="rounded-lg border border-theme-accent-3 bg-brown-6 px-5 py-3">
                <flux:heading size="lg" class="text-zinc-900!">
                    {{ __('Geregistreerde wijzigingen') }}
                </flux:heading>
            </div>

            @forelse ($logs as $log)
                <div class="rounded-lg border border-theme-accent-3 bg-brown-6 p-5">

                    {{-- Identificatie historisch exemplaar --}}
                    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">

                        <div class="min-w-0">

                            <flux:heading size="lg" class="break-words">
                                {{ $log->object_name }}
                            </flux:heading>

                            <flux:text class="mt-1 text-zinc-700!">
                                {{ $log->copy_type->label() }}
                                ·
                                {{ __('Exemplaar') }} #{{ $log->copy_id }}
                            </flux:text>

                            <flux:text class="mt-1 text-zinc-700!">
                                {{ $log->entity_type->label() }}
                                #{{ $log->entity_id }}
                            </flux:text>

                        </div>

                        <span class="rounded-full px-3 py-1 text-sm font-medium {{ $log->action->badgeClasses() }}">
                            {{ $log->action->label() }}
                        </span>

                    </div>

                    {{-- Historische veldwaarden --}}
                    @include('backend.personal-collection.history.partials.change-values', [
                        'log' => $log,
                        'presentationService' => $presentationService,
                    ])

                </div>

            @empty

                <div class="rounded-lg border border-theme-accent-3 bg-brown-6 p-6 text-center text-zinc-700">
                    {{ __('Geen wijzigingen beschikbaar.') }}
                </div>
            @endforelse

        </div>

        {{-- Paginering --}}
        @if ($logs->hasPages())
            <div>
                {{ $logs->links() }}
            </div>
        @endif

    </div>

</x-layouts::app>
