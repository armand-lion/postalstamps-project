<div class="flex items-start max-md:flex-col">

    {{-- Instellingennavigatie --}}
    <div class="me-10 w-full pb-4 md:w-[220px] md:shrink-0">

        <flux:navlist aria-label="{{ __('Settings') }}"
            class="space-y-2 rounded-lg border border-theme-accent-3 bg-brown-6 p-3">

            <flux:navlist.item :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" wire:navigate
                class="text-zinc-900! hover:bg-brown-5! data-current:bg-brown-5! data-current:font-semibold!">

                {{ __('Profile') }}

            </flux:navlist.item>

            <flux:navlist.item :href="route('security.edit')" :current="request()->routeIs('security.edit')"
                wire:navigate
                class="text-zinc-900! hover:bg-brown-5! data-current:bg-brown-5! data-current:font-semibold!">

                {{ __('Security') }}

            </flux:navlist.item>

            <flux:navlist.item :href="route('appearance.edit')" :current="request()->routeIs('appearance.edit')"
                wire:navigate
                class="text-zinc-900! hover:bg-brown-5! data-current:bg-brown-5! data-current:font-semibold!">

                {{ __('Appearance') }}

            </flux:navlist.item>

            <flux:navlist.item :href="route('catalog-preferences.edit')"
                :current="request()->routeIs('catalog-preferences.edit')" wire:navigate
                class="text-zinc-900! hover:bg-brown-5! data-current:bg-brown-5! data-current:font-semibold!">

                {{ __('Catalogusvoorkeuren') }}

            </flux:navlist.item>

        </flux:navlist>

    </div>

    <flux:separator class="bg-theme-accent-3! md:hidden" />

    {{-- Inhoud instellingenpagina --}}
    <div class="min-w-0 flex-1 self-stretch max-md:pt-6">

        <flux:heading class="text-zinc-900!">
            {{ $heading ?? '' }}
        </flux:heading>

        <flux:subheading class="text-zinc-700!">
            {{ $subheading ?? '' }}
        </flux:subheading>

        <div class="mt-5 w-full max-w-lg">

            {{ $slot }}

        </div>

    </div>

</div>
