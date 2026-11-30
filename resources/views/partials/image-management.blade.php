        {{-- Centraal afbeeldingsbeheer --}}
        <div class="rounded-xl border border-theme-accent-1 bg-brown-6 p-4 md:p-6">

            <flux:heading size="lg">
                {{ $sectionTitle }}
            </flux:heading>

            <flux:text class="mt-2">
                {{ $sectionDescription ?? __('Voeg eigen afbeeldingen toe van de voorzijde, achterzijde of bijzondere details.') }}
            </flux:text>

            <form method="POST" action="{{ route($routePrefix . '.store', $copy) }}" enctype="multipart/form-data"
                class="mt-6 flex flex-col gap-4">
                @csrf

                {{-- Afbeelding selecteren met live preview --}}
                <flux:field x-data="{
                    preview: null,
                    updatePreview(event) {
                        const file = event.target.files[0];
                
                        if (this.preview) {
                            URL.revokeObjectURL(this.preview);
                            this.preview = null;
                        }
                
                        if (file && file.type.startsWith('image/')) {
                            this.preview = URL.createObjectURL(file);
                        }
                    }
                }">
                    <flux:label>
                        <span class="flex items-center gap-1">
                            {{ __('Afbeelding selecteren') }}
                            <span class="text-red-600">*</span>
                        </span>
                    </flux:label>

                    {{-- Bestand selecteren --}}
                    <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required
                        x-on:change="updatePreview($event)"
                        class="block w-full rounded-lg border border-theme-accent-3 bg-brown-5 p-2 text-sm text-zinc-900">

                    <flux:error name="image" />

                    {{-- Live preview --}}
                    <div x-show="preview" x-cloak class="mt-4 rounded-lg border border-theme-accent-3 bg-brown-5 p-4">
                        <flux:text class="mb-3 font-medium">
                            {{ __('Voorbeeld afbeelding') }}
                        </flux:text>

                        <div class="flex justify-center">
                            <img x-bind:src="preview" alt="{{ __('Voorbeeld van geselecteerde afbeelding') }}"
                                class="max-h-64 max-w-full rounded-lg border border-theme-accent-3 object-contain">
                        </div>
                    </div>

                </flux:field>

                {{-- Afbeeldingstype --}}
                <flux:field>
                    <flux:label>
                        <span class="flex items-center gap-1">
                            {{ __('Afbeeldingstype') }}
                            <span class="text-red-600">*</span>
                        </span>
                    </flux:label>

                    <div x-data="{
                        selectedType: @js(old('image_type', 'front')),
                        selectedName: @js(
    __(
        match (old('image_type', 'front')) {
            'back' => 'Achterzijde',
            'detail' => 'Detail',
            default => 'Voorzijde',
        },
    ),
)
                    }" class="w-full sm:w-80">

                        <input type="hidden" name="image_type" x-model="selectedType">

                        <flux:dropdown position="bottom" align="start" class="block w-full">

                            <flux:button type="button" icon-trailing="chevron-down"
                                class="w-full min-w-0 justify-between! border-theme-accent-3! bg-brown-5! text-zinc-900! hover:bg-brown-5!">

                                <span x-text="selectedName" class="min-w-0 truncate text-left"></span>

                            </flux:button>

                            <flux:menu class="min-w-48 border-theme-accent-3! bg-brown-6!">

                                <flux:menu.item as="button" type="button"
                                    x-on:click="
                                        selectedType = 'front';
                                        selectedName = @js(__('Voorzijde'));
                                    "
                                    class="w-full cursor-pointer text-zinc-900! hover:bg-brown-5!">
                                    {{ __('Voorzijde') }}
                                </flux:menu.item>

                                <flux:menu.item as="button" type="button"
                                    x-on:click="
                                        selectedType = 'back';
                                        selectedName = @js(__('Achterzijde'));
                                    "
                                    class="w-full cursor-pointer text-zinc-900! hover:bg-brown-5!">
                                    {{ __('Achterzijde') }}
                                </flux:menu.item>

                                <flux:menu.item as="button" type="button"
                                    x-on:click="
                                        selectedType = 'detail';
                                        selectedName = @js(__('Detail'));
                                    "
                                    class="w-full cursor-pointer text-zinc-900! hover:bg-brown-5!">
                                    {{ __('Detail') }}
                                </flux:menu.item>

                            </flux:menu>

                        </flux:dropdown>

                    </div>

                    <flux:error name="image_type" />
                </flux:field>

                {{-- Alternatieve tekst --}}
                <flux:field>
                    <flux:label for="alt_text">
                        {{ __('Alternatieve tekst') }}
                    </flux:label>

                    <input type="text" id="alt_text" name="alt_text" value="{{ old('alt_text') }}" maxlength="255"
                        class="block h-10 w-full rounded-lg border border-theme-accent-3 bg-brown-5 px-3 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-theme-accent-3 focus:outline-none focus:ring-2 focus:ring-theme-accent-3 focus:ring-offset-2 focus:ring-offset-brown-5">

                    <flux:error name="alt_text" />
                </flux:field>

                {{-- Uploadknop --}}
                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary" icon="arrow-up-tray" class="bg-brown-2!">
                        {{ __('Afbeelding uploaden') }}
                    </flux:button>
                </div>

            </form>

            {{-- Reeds opgeslagen afbeeldingen --}}
            <div class="mt-8 border-t border-theme-accent-3 pt-6">

                <flux:heading size="md">
                    {{ __('Opgeslagen afbeeldingen') }}
                </flux:heading>

                @if ($copy->images->isNotEmpty())

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">

                        @foreach ($copy->images as $image)
                            <div class="overflow-hidden rounded-lg border border-theme-accent-3 bg-brown-5">

                                {{-- Afbeelding --}}
                                <div class="flex h-48 items-center justify-center p-3">
                                    <img src="{{ $usePublicStorage ?? false
                                        ? asset('storage/' . $image->path)
                                        : route($routePrefix . '.show', [$copy, $image]) }}"
                                        alt="{{ $image->alt_text ?: $imageAltText }}"
                                        class="max-h-full max-w-full rounded-lg object-contain" loading="lazy">
                                </div>

                                {{-- Afbeeldingsgegevens --}}
                                <div class="border-t border-theme-accent-3 p-3">

                                    <flux:text class="font-medium">
                                        {{ __(
                                            match ($image->image_type) {
                                                'front' => 'Voorzijde',
                                                'back' => 'Achterzijde',
                                                'detail' => 'Detail',
                                                default => 'Afbeelding',
                                            },
                                        ) }}
                                    </flux:text>

                                    @if ($image->alt_text)
                                        <flux:text class="mt-1 text-sm">
                                            {{ $image->alt_text }}
                                        </flux:text>
                                    @endif

                                </div>
                                {{-- Afbeelding bewerken --}}
                                <div x-data="{
                                    preview: null,
                                    updatePreview(event) {
                                        const file = event.target.files[0];
                                
                                        if (this.preview) {
                                            URL.revokeObjectURL(this.preview);
                                            this.preview = null;
                                        }
                                
                                        if (file && file.type.startsWith('image/')) {
                                            this.preview = URL.createObjectURL(file);
                                        }
                                    }
                                }" class="border-t border-theme-accent-3 p-3">
                                    <form method="POST"
                                        action="{{ route($routePrefix . '.update', [$copy, $image]) }}"
                                        enctype="multipart/form-data" class="flex flex-col gap-4">
                                        @csrf
                                        @method('PATCH')

                                        {{-- Afbeeldingstype --}}
                                        <flux:field>
                                            <flux:label>
                                                {{ __('Afbeeldingstype') }}
                                            </flux:label>

                                            <div x-data="{
                                                selectedType: @js($image->image_type),
                                                selectedName: @js(
    __(
        match ($image->image_type) {
            'front' => 'Voorzijde',
            'back' => 'Achterzijde',
            'detail' => 'Detail',
            default => 'Voorzijde',
        },
    ),
)
                                            }">

                                                <input type="hidden" name="image_type" x-model="selectedType">

                                                <flux:dropdown position="bottom" align="start" class="block w-full">

                                                    <flux:button type="button" icon-trailing="chevron-down"
                                                        class="w-full min-w-0 justify-between! border-theme-accent-3! bg-brown-5! text-zinc-900! hover:bg-brown-5!">
                                                        <span x-text="selectedName"
                                                            class="min-w-0 truncate text-left"></span>
                                                    </flux:button>

                                                    <flux:menu class="min-w-48 border-theme-accent-3! bg-brown-6!">

                                                        <flux:menu.item as="button" type="button"
                                                            x-on:click="
                                                                selectedType = 'front';
                                                                selectedName = @js(__('Voorzijde'));
                                                            "
                                                            class="w-full cursor-pointer text-zinc-900! hover:bg-brown-5!">
                                                            {{ __('Voorzijde') }}
                                                        </flux:menu.item>

                                                        <flux:menu.item as="button" type="button"
                                                            x-on:click="
                                                                selectedType = 'back';
                                                                selectedName = @js(__('Achterzijde'));
                                                            "
                                                            class="w-full cursor-pointer text-zinc-900! hover:bg-brown-5!">
                                                            {{ __('Achterzijde') }}
                                                        </flux:menu.item>

                                                        <flux:menu.item as="button" type="button"
                                                            x-on:click="
                                                            selectedType = 'detail';
                                                            selectedName = @js(__('Detail'));
                                                        "
                                                            class="w-full cursor-pointer text-zinc-900! hover:bg-brown-5!">
                                                            {{ __('Detail') }}
                                                        </flux:menu.item>

                                                    </flux:menu>

                                                </flux:dropdown>

                                            </div>

                                            <flux:error name="image_type" />
                                        </flux:field>
                                        {{-- Alternatieve tekst --}}
                                        <flux:field>
                                            <flux:label for="alt_text_{{ $image->id }}">
                                                {{ __('Alternatieve tekst') }}
                                            </flux:label>

                                            <input type="text" id="alt_text_{{ $image->id }}" name="alt_text"
                                                value="{{ $image->alt_text }}" maxlength="255"
                                                class="block h-10 w-full rounded-lg border border-theme-accent-3 bg-brown-5 px-3 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-theme-accent-3 focus:outline-none focus:ring-2 focus:ring-theme-accent-3 focus:ring-offset-2 focus:ring-offset-brown-5">

                                            <flux:error name="alt_text" />
                                        </flux:field>

                                        {{-- Afbeelding vervangen --}}
                                        <flux:field>
                                            <flux:label for="image_{{ $image->id }}">
                                                {{ __('Afbeelding vervangen') }}
                                            </flux:label>

                                            <input type="file" id="image_{{ $image->id }}" name="image"
                                                accept=".jpg,.jpeg,.png,.webp" x-on:change="updatePreview($event)"
                                                class="block w-full rounded-lg border border-theme-accent-3 bg-brown-5 p-2 text-sm text-zinc-900">

                                            <flux:error name="image" />
                                        </flux:field>

                                        {{-- Preview van vervangende afbeelding --}}
                                        <div x-show="preview" x-cloak
                                            class="rounded-lg border border-theme-accent-3 bg-brown-6 p-3">
                                            <flux:text class="mb-3">
                                                {{ __('Voorbeeld nieuwe afbeelding') }}
                                            </flux:text>

                                            <div class="flex justify-center">
                                                <img x-bind:src="preview"
                                                    alt="{{ __('Voorbeeld van vervangende afbeelding') }}"
                                                    class="max-h-48 max-w-full rounded-lg object-contain">
                                            </div>
                                        </div>

                                        {{-- Wijzigingen opslaan --}}
                                        <div class="flex justify-end">
                                            <flux:button type="submit" variant="primary" icon="check"
                                                class="bg-brown-2!">
                                                {{ __('Wijzigingen opslaan') }}
                                            </flux:button>
                                        </div>

                                    </form>

                                    {{-- Afbeelding verwijderen met centrale bevestigingsmodal --}}
                                    <div class="flex justify-end">
                                        <form method="POST"
                                            action="{{ route($routePrefix . '.destroy', [$copy, $image]) }}"
                                            onsubmit="event.preventDefault(); openDeleteModal(this);">

                                            @csrf
                                            @method('DELETE')

                                            <flux:button type="submit" variant="danger" icon="trash"
                                                class="mt-3">
                                                {{ __('Afbeelding verwijderen') }}
                                            </flux:button>

                                        </form>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                    </div>
                @else
                    <flux:text class="mt-4">
                        {{ __('Er zijn nog geen afbeeldingen toegevoegd.') }}
                    </flux:text>

                @endif

            </div>

        </div>
        {{-- Centrale verwijdermodal --}}
        @include('components.delete-confirm-modal')
