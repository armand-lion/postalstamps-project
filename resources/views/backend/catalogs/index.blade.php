<x-layouts::app :title="__('Catalogi beheren')">

    <div class="flex flex-col gap-6 p-4 md:p-6">

        {{-- Paginatitel --}}
        <div
            class="rounded-xl flex flex-col justify-between gap-4 sm:flex-row sm:items-center bg-brown-6 rounded-lg border border-theme-accent-1 p-5">
            <div>
                <flux:heading size="xl">
                    {{ __('Catalogi beheren') }}
                </flux:heading>

                <flux:text class="mt-2">
                    {{ __('Beheer postzegelcatalogi en hun edities.') }}
                </flux:text>
            </div>

            @if (auth()->user()?->is_admin === true)
                <flux:button :href="route('backend.catalogs.create')" variant="primary" icon="plus"
                    class="bg-brown-2 hover:bg-brown-1">
                    {{ __('Catalogus toevoegen') }}
                </flux:button>
            @endif

            {{-- Succesmelding en foutmelding --}}
            @include('partials.flash-messages')
        </div>
        {{-- Zoekfunctie --}}
        <form method="GET" action="{{ route('backend.catalogs.index') }}"
            class="flex flex-col gap-4 rounded-xl border border-theme-accent-1 bg-brown-6 p-4 dark:border-neutral-700 sm:flex-row sm:items-end">

            {{-- Zoeken --}}
            <flux:field class="flex-1">
                <flux:label>
                    {{ __('Zoeken') }}
                </flux:label>

                <div class="relative w-full">

                    <flux:icon.magnifying-glass
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-zinc-500" />

                    <input type="search" name="search" value="{{ request('search') }}"
                        placeholder="{{ __('Naam, afkorting of uitgever') }}"
                        class="w-full rounded-lg border border-theme-accent-3 bg-brown-5 py-2 pr-3 pl-10 text-sm text-zinc-900
                                placeholder:text-zinc-500
                                focus:border-theme-accent-3
                                focus:outline-none
                                focus:ring-2
                                focus:ring-theme-accent-3
                                focus:ring-offset-2
                                focus:ring-offset-brown-6" />

                </div>
            </flux:field>

            {{-- Acties --}}
            <div class="flex gap-2">

                <flux:button type="submit" variant="primary" class="bg-brown-2 hover:bg-brown-1">
                    {{ __('Filteren') }}
                </flux:button>

                <flux:button :href="route('backend.catalogs.index')" variant="ghost"
                    class="hover:text-brown-2! hover:bg-transparent!">
                    {{ __('Wissen') }}
                </flux:button>

            </div>
        </form>

        {{-- Catalogusoverzicht --}}
        <div class="overflow-hidden rounded-xl border border-theme-accent-1 bg-brown-6 dark:border-neutral-700">

            <div class="border-b border-brown-2 px-4 py-3 dark:border-neutral-700">
                <flux:heading size="lg">
                    {{ __('Catalogi') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ trans_choice(':count catalogus gevonden|:count catalogi gevonden', $catalogs->total()) }}
                </flux:text>
            </div>

            @if ($catalogs->isEmpty())

                <div class="p-8 text-center">
                    <flux:heading>
                        {{ __('Geen catalogi gevonden') }}
                    </flux:heading>

                    <flux:text class="mt-2">
                        {{ __('Voeg een catalogus toe of pas de zoekopdracht aan.') }}
                    </flux:text>

                    @if (auth()->user()?->is_admin === true)
                        <div class="mt-4">
                            <flux:button :href="route('backend.catalogs.create')" variant="primary">
                                {{ __('Eerste catalogus toevoegen') }}
                            </flux:button>
                        </div>
                    @endif
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">

                            <thead class="bg-brown-5 text-brown-2 dark:bg-neutral-900 dark:text-neutral-300">
                                <tr>
                                    <th class="px-4 py-3 font-medium">{{ __('Naam') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Afkorting') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Uitgever') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Landen') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Edities') }}</th>
                                    <th class="px-4 py-3 text-right font-medium">{{ __('Acties') }}</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-brown-4 dark:divide-neutral-700">

                                @foreach ($catalogs as $catalog)
                                    <tr class="transition-colors hover:bg-brown-4!">

                                        {{-- Naam --}}
                                        <td class="px-4 py-3 font-medium">
                                            <a href="{{ route('backend.catalogs.show', $catalog) }}"
                                                class="underline decoration-neutral-300 underline-offset-4 hover:decoration-current">
                                                {{ $catalog->name }}
                                            </a>
                                        </td>

                                        {{-- Afkorting --}}
                                        <td class="px-4 py-3">
                                            {{ $catalog->abbreviation ?? '—' }}
                                        </td>

                                        {{-- Uitgever --}}
                                        <td class="px-4 py-3">
                                            {{ $catalog->publisher ?? '—' }}
                                        </td>

                                        {{-- Aantal landen --}}
                                        <td class="px-4 py-3">
                                            {{ $catalog->countries_count }}
                                        </td>

                                        {{-- Aantal edities --}}
                                        <td class="px-4 py-3">
                                            {{ $catalog->editions_count }}
                                        </td>

                                        {{-- Acties --}}
                                        <td class="px-4 py-3">
                                            <div class="flex flex-wrap justify-end gap-2">

                                                {{-- Bekijken --}}
                                                <flux:button :href="route('backend.catalogs.show', $catalog)"
                                                    size="sm" variant="ghost" icon="eye">
                                                    {{ __('Bekijken') }}
                                                </flux:button>

                                                @if (auth()->user()?->is_admin === true)
                                                    {{-- Bewerken --}}
                                                    <flux:button :href="route('backend.catalogs.edit', $catalog)"
                                                        size="sm" variant="ghost" icon="pencil">
                                                        {{ __('Bewerken') }}
                                                    </flux:button>

                                                    {{-- Verwijderen --}}
                                                    <form method="POST"
                                                        action="{{ route('backend.catalogs.destroy', $catalog) }}"
                                                        class="delete-confirm-form">
                                                        @csrf
                                                        @method('DELETE')

                                                        <flux:button type="button" size="sm" variant="ghost"
                                                            icon="trash" class="text-red-600 dark:text-red-400"
                                                            onclick="openDeleteModal(this.closest('form'))">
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

                    {{-- Paginering --}}
                    <div class="border-t border-brown-4 p-4 dark:border-neutral-700">
                        {{ $catalogs->links() }}
                    </div>

            @endif

        </div>

    </div>

    @if (auth()->user()?->is_admin === true)
        @include('components.delete-confirm-modal')
    @endif

</x-layouts::app>
