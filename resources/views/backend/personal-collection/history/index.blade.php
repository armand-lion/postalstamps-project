<x-layouts::app :title="__('Persoonlijke wijzigingsgeschiedenis')">

    <div class="flex flex-col gap-6 p-4 md:p-6">

        {{-- Paginakop --}}
        <div
            class="flex flex-col justify-between gap-4 rounded-lg border border-theme-accent-3 bg-brown-6 p-5 sm:flex-row sm:items-center">

            <div>

                <flux:heading size="xl">
                    {{ __('Persoonlijke wijzigingsgeschiedenis') }}
                </flux:heading>

                <flux:text class="mt-2 text-zinc-700!">
                    {{ __('Bekijk de geregistreerde wijzigingen binnen je persoonlijke verzameling.') }}
                </flux:text>

            </div>

            <div class="flex flex-wrap gap-3">

                <flux:button :href="route('backend.stamp-copies.index')" icon="arrow-left"
                    class="border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                    {{ __('Mijn postzegels') }}
                </flux:button>

                <flux:button :href="route('backend.collectible-copies.index')" icon="arrow-left"
                    class="border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                    {{ __('Mijn verzamelobjecten') }}
                </flux:button>

            </div>

        </div>

        {{-- Samenvatting --}}
        <div class="rounded-lg border border-theme-accent-3 bg-brown-6 p-5">

            <flux:text class="text-zinc-700!">
                {{ __('Aantal wijzigingsbatches') }}
            </flux:text>

            <div class="mt-2 text-2xl font-semibold text-zinc-900">
                {{ $batches->total() }}
            </div>

        </div>

        {{-- Geschiedenistabel --}}
        @include('backend.personal-collection.history.partials.batches-table', [
            'batches' => $batches,
            'showCopyCount' => true,
        ])

    </div>

</x-layouts::app>
