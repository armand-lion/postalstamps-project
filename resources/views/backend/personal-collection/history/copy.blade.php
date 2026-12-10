<x-layouts::app :title="__('Wijzigingsgeschiedenis persoonlijk exemplaar')">

    @php
        $isStampCopy = $copyType === \App\Enums\PersonalCollectionCopyType::StampCopy;

        $objectName = $isStampCopy
            ? $copy->stamp?->translationWithFallback()?->name ?? $copy->stamp?->name
            : $copy->collectible?->name;

        $editRoute = $isStampCopy ? 'backend.stamp-copies.edit' : 'backend.collectible-copies.edit';
    @endphp

    <div class="flex flex-col gap-6 p-4 md:p-6">

        {{-- Paginakop --}}
        <div
            class="flex flex-col justify-between gap-4 rounded-lg border border-theme-accent-3 bg-brown-6 p-5 sm:flex-row sm:items-center">

            <div>

                <flux:heading size="xl">
                    {{ __('Wijzigingsgeschiedenis persoonlijk exemplaar') }}
                </flux:heading>

                <flux:text class="mt-2 text-zinc-700!">
                    {{ __('Bekijk de wijzigingsbatches waarin dit persoonlijke exemplaar voorkomt.') }}
                </flux:text>

            </div>

            <div class="flex flex-wrap gap-3">

                <flux:button :href="route($editRoute, $copy)" icon="arrow-left"
                    class="border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                    {{ __('Terug naar exemplaar') }}
                </flux:button>

                <flux:button :href="route('backend.personal-collection.history.index')" icon="arrow-path"
                    class="border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                    {{ __('Volledige wijzigingsgeschiedenis') }}
                </flux:button>

            </div>

        </div>

        {{-- Identificatie persoonlijk exemplaar --}}
        <div class="rounded-lg border border-theme-accent-3 bg-brown-6 p-5">

            <flux:heading size="lg">
                {{ $objectName ?? '—' }}
            </flux:heading>

            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Type exemplaar') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        {{ $copyType->label() }}
                    </dd>
                </div>

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Exemplaarnummer') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        #{{ $copy->id }}
                    </dd>
                </div>

                <div>
                    <dt class="font-medium text-zinc-700">
                        {{ __('Aantal wijzigingsbatches') }}
                    </dt>

                    <dd class="mt-1 text-zinc-900">
                        {{ $batches->total() }}
                    </dd>
                </div>

            </dl>

        </div>

        {{-- Toelichting gemengde wijzigingsbatches --}}
        <div class="rounded-lg border border-theme-accent-3 bg-brown-5 p-4">

            <div class="flex items-start gap-3">

                <flux:icon.information-circle class="mt-0.5 size-5 shrink-0 text-zinc-700" />

                <flux:text class="text-sm text-zinc-900!">
                    {{ __('Het aantal wijzigingen heeft uitsluitend betrekking op dit exemplaar. De detailpagina toont alle wijzigingen binnen de geselecteerde batch, waaronder eventuele wijzigingen aan andere exemplaren in je persoonlijke verzameling.') }}
                </flux:text>

            </div>

        </div>

        {{-- Geschiedenistabel --}}
        @include('backend.personal-collection.history.partials.batches-table', [
            'batches' => $batches,
            'showCopyCount' => false,
        ])

    </div>

</x-layouts::app>
