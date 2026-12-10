@php
    $rows = $presentationService->changeRows($log);
@endphp

<div class="overflow-hidden rounded-lg border border-theme-accent-3">

    <div class="overflow-x-auto">

        <table class="w-full table-fixed text-left text-sm text-zinc-900">

            <thead class="border-b border-theme-accent-3 bg-brown-5">

                <tr>
                    <th scope="col" class="w-1/4 px-4 py-3">
                        {{ __('Veld') }}
                    </th>

                    <th scope="col" class="px-4 py-3">
                        {{ __('Oude waarde') }}
                    </th>

                    <th scope="col" class="px-4 py-3">
                        {{ __('Nieuwe waarde') }}
                    </th>
                </tr>

            </thead>

            <tbody class="divide-y divide-theme-accent-3">

                @forelse ($rows as $row)
                    <tr>

                        <td class="break-words px-4 py-3 align-top font-medium">
                            {{ $row['label'] }}
                        </td>

                        <td
                            class="break-words px-4 py-3 align-top {{ $row['old_value'] !== null ? 'bg-red-50 text-red-900' : 'text-zinc-500' }}">
                            <span class="whitespace-pre-wrap">{{ $row['old_value'] ?? '—' }}</span>
                        </td>

                        <td
                            class="break-words px-4 py-3 align-top {{ $row['new_value'] !== null ? 'bg-green-50 text-green-900' : 'text-zinc-500' }}">
                            <span class="whitespace-pre-wrap">{{ $row['new_value'] ?? '—' }}</span>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-zinc-700">
                            {{ __('Geen historische veldwaarden beschikbaar.') }}
                        </td>
                    </tr>
                @endforelse

            </tbody>

        </table>

    </div>

</div>
