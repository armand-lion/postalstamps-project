<?php

use Livewire\Component;

new class extends Component {}; ?>

<section class="my-8 w-full space-y-6 rounded-lg border border-theme-accent-3 bg-brown-6 p-6 text-zinc-900">

    <div>

        <flux:heading size="lg" class="text-zinc-900!">
            {{ __('Delete account') }}
        </flux:heading>

        <flux:subheading class="mt-2 text-zinc-900!">
            {{ __('Delete your account and all of its resources') }}
        </flux:subheading>

    </div>

    <div class="flex justify-end">

        <flux:modal.trigger name="confirm-user-deletion">

            <flux:button variant="danger" data-test="delete-user-button">

                {{ __('Delete account') }}

            </flux:button>

        </flux:modal.trigger>

    </div>

    <livewire:pages::settings.delete-user-modal />

</section>
