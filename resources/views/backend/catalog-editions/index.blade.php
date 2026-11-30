<x-layouts::app :title="__('Catalogusedities')">

    <div class="flex flex-col gap-6 p-4 md:p-6">

        {{-- Paginakop --}}
        <div
            class="rounded-lg border border-theme-accent-1 bg-brown-6 p-5 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <flux:heading size="xl">
                    {{ __('Catalogusedities') }}
                </flux:heading>

                <flux:text class="mt-2">
                    {{ __('Overzicht van de edities die bij deze catalogus horen.') }}
                </flux:text>

                <flux:text class="mt-1 font-medium">
                    {{ $catalog->name }}
                </flux:text>
            </div>

            <div class="flex flex-wrap gap-3">

                <flux:button :href="route('backend.catalogs.show', $catalog)" variant="ghost" icon="arrow-left">
                    {{ __('Terug naar catalogus') }}
                </flux:button>

                @if (auth()->user()?->is_admin === true)
                    <flux:button :href="route('backend.catalogs.editions.create', $catalog)"
                        class="bg-brown-1 hover:bg-brown-2" variant="primary" icon="plus">
                        {{ __('Editie toevoegen') }}
                    </flux:button>

                    {{-- Excel-import --}}
                    <flux:button :href="route('backend.catalogs.editions.import.create', $catalog)"
                        icon="arrow-down-tray"
                        class="border border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                        {{ __('Excel importeren') }}
                    </flux:button>
                @endif

                {{-- Catalogusedities vergelijken --}}
                @if ($editions->count() >= 2)
                    <flux:button :href="route('backend.catalogs.editions.compare', $catalog)" icon="arrows-right-left"
                        class="border border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">

                        {{ __('Catalogusedities vergelijken') }}

                    </flux:button>
                @endif

            </div>


        </div>
        {{-- Succesmelding en foutmelding --}}
        @include('partials.flash-messages')

        {{-- Overzicht catalogusedities --}}
        <section
            class="flex flex-col gap-4 overflow-hidden rounded-xl border border-theme-accent-1 bg-brown-6 dark:border-neutral-700">

            <div class="border-b border-theme-accent-1 bg-brown-6 px-4 py-3 dark:border-neutral-700">

                <flux:heading size="lg">
                    {{ __('Catalogusedities') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('Overzicht van de edities die bij deze catalogus horen.') }}
                </flux:text>

            </div>

            <div>

                @if ($editions->isEmpty())

                    {{-- Geen catalogusedities --}}
                    <div class="p-4 py-8 text-center">

                        <flux:icon.book-open class="mx-auto mb-4 size-10 text-neutral-400" />

                        <flux:heading size="lg">
                            {{ __('Geen catalogusedities gevonden') }}
                        </flux:heading>

                        <flux:text class="mt-2">
                            {{ __('Er zijn nog geen edities aan deze catalogus toegevoegd.') }}
                        </flux:text>

                    </div>
                @else
                    {{-- Tabel met catalogusedities --}}
                    <div class="w-full overflow-x-auto">

                        <table class="w-full text-left text-sm">

                            {{-- Kolomkoppen --}}
                            <thead class="bg-brown-5 text-brown-2 dark:bg-neutral-900 dark:text-neutral-300">
                                <tr>
                                    <th class="px-4 py-3 font-medium">
                                        {{ __('Editienaam') }}
                                    </th>

                                    <th class="px-4 py-3 font-medium">
                                        {{ __('Editiejaar') }}
                                    </th>

                                    <th class="px-4 py-3 font-medium">
                                        {{ __('Publicatiedatum') }}
                                    </th>

                                    <th class="px-4 py-3 font-medium">
                                        {{ __('Valuta') }}
                                    </th>

                                    <th class="px-4 py-3 text-right font-medium">
                                        {{ __('Acties') }}
                                    </th>
                                </tr>
                            </thead>

                            {{-- Tabelrijen --}}
                            <tbody class="divide-y divide-brown-4 dark:divide-neutral-700">

                                @foreach ($editions as $edition)
                                    <tr class="transition-colors hover:bg-brown-5!">

                                        {{-- Editienaam --}}
                                        <td class="px-4 py-3 font-medium">
                                            {{ $edition->edition_name }}
                                        </td>

                                        {{-- Editiejaar --}}
                                        <td class="px-4 py-3">
                                            {{ $edition->edition_year }}
                                        </td>

                                        {{-- Publicatiedatum --}}
                                        <td class="px-4 py-3">
                                            {{ $edition->publication_date?->format('d-m-Y') ?? '—' }}
                                        </td>

                                        {{-- Valuta --}}
                                        <td class="px-4 py-3">
                                            {{ $edition->currency ?? '—' }}
                                        </td>

                                        {{-- Acties --}}
                                        <td class="px-4 py-3">

                                            <div class="flex flex-wrap items-center justify-end gap-2">

                                                {{-- Bekijken --}}
                                                <flux:button
                                                    :href="route('backend.catalogs.editions.show', [$catalog, $edition])"
                                                    size="sm" variant="ghost" icon="eye">
                                                    {{ __('Bekijken') }}
                                                </flux:button>

                                                @if (auth()->user()?->is_admin === true)
                                                    {{-- Bewerken --}}
                                                    <flux:button
                                                        :href="route('backend.catalogs.editions.edit', [$catalog, $edition])"
                                                        size="sm" variant="ghost" icon="pencil">
                                                        {{ __('Bewerken') }}
                                                    </flux:button>

                                                    {{-- Verwijderen --}}
                                                    <form method="POST"
                                                        action="{{ route('backend.catalogs.editions.destroy', [$catalog, $edition]) }}"
                                                        onsubmit="event.preventDefault(); openDeleteModal(this);">
                                                        @csrf
                                                        @method('DELETE')

                                                        <flux:button type="submit" size="sm" variant="ghost"
                                                            icon="trash" class="text-red-600!">
                                                            {{ __('Verwijderen') }}
                                                        </flux:button>
                                                    </form>
                                                @endif

                                            </div>

                                        </td>

                                    </tr>
                                @endforeach

                            </tbody>

                        </table>

                    </div>

                @endif

            </div>

        </section>

        @if (auth()->user()?->is_admin === true)
            @include('components.delete-confirm-modal')
        @endif

    </div>

</x-layouts::app>
