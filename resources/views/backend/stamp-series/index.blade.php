<x-layouts::app :title="__('Postzegelseries beheren')">
    <div class="flex flex-col gap-6 p-4 md:p-6">

        {{-- Paginatitel --}}
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <flux:heading size="xl">
                    {{ __('Postzegelseries beheren') }}
                </flux:heading>

                <flux:text class="mt-2">
                    {{ __('Beheer de postzegelseries waartoe je postzegels behoren.') }}
                </flux:text>
            </div>

            @if (auth()->user()?->is_admin === true)
                <flux:button :href="route('backend.stamp-series.create')" variant="primary" icon="plus">
                    {{ __('Postzegelserie toevoegen') }}
                </flux:button>
            @endif
        </div>

        {{-- Succesmelding en foutmelding --}}
        @include('partials.flash-messages')

        {{-- Overzicht --}}
        <div class="overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">

            <div class="border-b border-neutral-200 px-4 py-3 dark:border-neutral-700">
                <flux:heading size="lg">
                    {{ __('Postzegelseries') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ trans_choice(__(':count stamp series found|:count stamp series found'), $series->total()) }}
                </flux:text>
            </div>

            @if ($series->isEmpty())
                <div class="p-8 text-center">
                    <flux:heading>
                        {{ __('Geen Postzegelseries gevonden') }}
                    </flux:heading>

                    <flux:text class="mt-2">
                        {{ __('Voeg een postzegelserie toe om je postzegels te groeperen.') }}
                    </flux:text>

                    @if (auth()->user()?->is_admin === true)
                        <div class="mt-4">
                            <flux:button :href="route('backend.stamp-series.create')" variant="primary">
                                {{ __('Eerste postzegelserie toevoegen') }}
                            </flux:button>
                        </div>
                    @endif
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-neutral-50 text-neutral-600 dark:bg-neutral-900 dark:text-neutral-300">
                            <tr>
                                <th class="px-4 py-3 font-medium">
                                    {{ __('Naam') }}
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    {{ __('Land') }}
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    {{ __('Uitgiftejaar') }}
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    {{ __('Aantal postzegels') }}
                                </th>

                                <th class="px-4 py-3 text-right font-medium">
                                    {{ __('Acties') }}
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                            @foreach ($series as $item)
                                <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-900/50">
                                    <td class="px-4 py-3 font-medium">
                                        <a href="{{ route('backend.stamp-series.show', $item) }}"
                                            class="underline decoration-neutral-300 underline-offset-4 hover:decoration-current">
                                            {{ $item->translationWithFallback()?->name ?? $item->name }}
                                        </a>
                                    </td>

                                    <td class="px-4 py-3">
                                        {{ $item->country?->translationWithFallback()?->name ?? ($item->country?->name ?? '—') }}
                                    </td>

                                    <td class="px-4 py-3">
                                        {{ $item->issue_year ?? '—' }}
                                    </td>

                                    <td class="px-4 py-3">
                                        {{ $item->stamps_count }}
                                    </td>

                                    {{-- Acties --}}
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap justify-end gap-2">

                                            {{-- Bekijken --}}
                                            <flux:button :href="route('backend.stamp-series.show', $item)"
                                                size="sm" variant="ghost" icon="eye">
                                                {{ __('Bekijken') }}
                                            </flux:button>

                                            @if (auth()->user()?->is_admin === true)
                                                {{-- Bewerken --}}
                                                <flux:button :href="route('backend.stamp-series.edit', $item)"
                                                    size="sm" variant="ghost" icon="pencil">
                                                    {{ __('Bewerken') }}
                                                </flux:button>

                                                {{-- Verwijderen --}}
                                                <form method="POST"
                                                    action="{{ route('backend.stamp-series.destroy', $item) }}"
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
                <div class="border-t border-neutral-200 p-4">
                    {{ $series->links() }}
                </div>
            @endif

        </div>
    </div>

    @if (auth()->user()?->is_admin === true)
        @include('components.delete-confirm-modal')
    @endif
</x-layouts::app>
