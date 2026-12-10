<?php

use App\Livewire\Attributes\TranslatedTitle;
use Livewire\Component;

new #[TranslatedTitle('Appearance settings')] class extends Component
{
    //
}; ?>

<section class="w-full min-h-full rounded-xl border border-theme-accent-3 bg-brown-6 p-6 text-zinc-900">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Appearance settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        <div class="my-8 w-full space-y-6 rounded-lg border border-theme-accent-3 bg-brown-6 p-6 text-zinc-900">

            <flux:radio.group
                x-data
                variant="segmented"
                x-model="$flux.appearance"
                class="border border-theme-accent-3! bg-brown-5!">
            <flux:radio value="light" icon="sun" class="text-zinc-900! hover:bg-brown-4! data-checked:bg-brown-6! data-checked:text-zinc-900! data-checked:shadow-sm!">{{ __('Light') }}</flux:radio>
            <flux:radio value="dark" icon="moon" class="text-zinc-900! hover:bg-brown-4! data-checked:bg-brown-6! data-checked:text-zinc-900! data-checked:shadow-sm!">{{ __('Dark') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop" class="text-zinc-900! hover:bg-brown-4! data-checked:bg-brown-6! data-checked:text-zinc-900! data-checked:shadow-sm!">{{ __('System') }}</flux:radio>
        </flux:radio.group>

        </div>
    </x-pages::settings.layout>
</section>
