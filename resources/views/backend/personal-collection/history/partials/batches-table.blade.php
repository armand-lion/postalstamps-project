<div class="overflow-hidden rounded-lg border border-theme-accent-3 bg-brown-6">

    <div class="overflow-x-auto">

        <table class="w-full text-left text-sm text-zinc-900">

            <thead class="border-b border-theme-accent-3 bg-brown-5">

                <tr>
                    <th scope="col" class="px-4 py-3">
                        {{ __('Datum en tijd') }}
                    </th>

                    <th scope="col" class="px-4 py-3">
                        {{ __('Bewerking') }}
                    </th>

                    <th scope="col" class="px-4 py-3">
                        {{ __('Omschrijving') }}
                    </th>

                    @if ($showCopyCount)
                        <th scope="col" class="px-4 py-3 text-center">
                            {{ __('Exemplaren') }}
                        </th>
                    @endif

                    <th scope="col" class="px-4 py-3 text-center">
                        {{ __('Wijzigingen') }}
                    </th>

                    <th scope="col" class="px-4 py-3 text-right">
                        {{ __('Acties') }}
                    </th>
                </tr>

            </thead>

            <tbody class="divide-y divide-theme-accent-3">

                @forelse ($batches as $batch)
                    <tr class="hover:bg-brown-5">

                        <td class="whitespace-nowrap px-4 py-3">
                            <x-datetime.local :value="$batch->created_at" format="d-m-Y H:i" />
                        </td>

                        <td class="px-4 py-3 font-medium">
                            {{ $batch->operation->label() }}
                        </td>

                        <td class="px-4 py-3">
                            {{ $batch->description ?? '—' }}
                        </td>

                        @if ($showCopyCount)
                            <td class="px-4 py-3 text-center">
                                {{ $batch->copy_count }}
                            </td>
                        @endif

                        <td class="px-4 py-3 text-center">
                            {{ $batch->logs_count }}
                        </td>

                        <td class="whitespace-nowrap px-4 py-3 text-right">

                            <flux:button :href="route('backend.personal-collection.history.show', $batch->id)"
                                size="sm" icon="eye"
                                class="border-theme-accent-3! bg-brown-6! text-zinc-900! hover:bg-brown-5!">
                                {{ __('Details bekijken') }}
                            </flux:button>

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="{{ $showCopyCount ? 6 : 5 }}" class="px-4 py-8 text-center text-zinc-700">
                            {{ __('Er is nog geen wijzigingsgeschiedenis beschikbaar.') }}
                        </td>
                    </tr>
                @endforelse

            </tbody>

        </table>

    </div>

</div>

@if ($batches->hasPages())
    <div class="mt-4">
        {{ $batches->links() }}
    </div>
@endif
