<?php

use App\Concerns\ProfileValidationRules;
use App\Livewire\Attributes\TranslatedTitle;
use App\Services\TimezoneConversionService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('Profile settings')] class extends Component
{
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public string $timezone = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = $user->email;
        $this->timezone = $user->timezone;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-saved', message: __('Profile updated.'));
    }

    /**
     * De persoonlijke tijdzone van de ingelogde gebruiker bijwerken.
     */
    public function updateTimezone(): void
    {
        $timezoneConversionService = app(TimezoneConversionService::class);

        $validated = $this->validate(
            [
                'timezone' => [
                    'bail',
                    'required',
                    'string',
                    'max:64',
                    function (string $attribute, mixed $value, Closure $fail) use ($timezoneConversionService): void {
                        if (! $timezoneConversionService->isValidTimezone($value)) {
                            $fail(__('Selecteer een geldige tijdzone.'));
                        }
                    },
                ],
            ],
            [
                'timezone.required' => __('Selecteer een tijdzone.'),
                'timezone.string' => __('Selecteer een geldige tijdzone.'),
                'timezone.max' => __('Selecteer een geldige tijdzone.'),
            ],
        );

        $user = Auth::user();

        $user->timezone = $validated['timezone'];

        $user->save();

        $this->dispatch('timezone-saved', message: __('Persoonlijke tijdzone opgeslagen.'));
    }

    /**
     * De beschikbare IANA-tijdzones ophalen.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function availableTimezones(): array
    {
        return app(TimezoneConversionService::class)->availableTimezones();
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full min-h-full rounded-xl border border-theme-accent-3 bg-brown-6 p-6 text-zinc-900">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">
        {{ __('Profile settings') }}
    </flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">

        {{-- Profielgegevens --}}
        <form wire:submit="updateProfileInformation"
            x-data
            x-on:input="$dispatch('profile-saved-hide')"
            x-on:submit="$dispatch('profile-saved-hide')"
            class="my-6 w-full space-y-6 rounded-lg border border-theme-accent-3 bg-brown-6 p-6">

            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name"
                class="[&_input]:border-theme-accent-3! [&_input]:bg-brown-5! [&_input]:text-zinc-900! [&_input]:focus:border-theme-accent-3! [&_input]:focus:ring-2! [&_input]:focus:ring-theme-accent-3/30! [&_input]:focus:ring-offset-0! [&_label]:text-zinc-900!" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email"
                    class="[&_input]:border-theme-accent-3! [&_input]:bg-brown-5! [&_input]:text-zinc-900! [&_input]:focus:border-theme-accent-3! [&_input]:focus:ring-2! [&_input]:focus:ring-theme-accent-3/30! [&_input]:focus:ring-offset-0! [&_label]:text-zinc-900!" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4 text-zinc-900!">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="cursor-pointer text-sm text-zinc-900! underline"
                                wire:click.prevent="resendVerificationNotification">

                                {{ __('Click here to re-send the verification email.') }}

                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex justify-end">

                <flux:button variant="primary" type="submit" wire:loading.attr="disabled"
                    wire:target="updateProfileInformation" data-test="update-profile-button"
                    class="border-theme-accent-3! bg-brown-1! text-white hover:bg-brown-2!">

                    {{ __('Save') }}

                </flux:button>

            </div>


            {{-- Succesmelding --}}
            <x-forms.success-message event="profile-saved" />
        </form>

        {{-- Persoonlijke tijdzone --}}
        <div class="my-8 w-full space-y-6 rounded-lg border border-theme-accent-3 bg-brown-6 p-6 text-zinc-900">

            <div>
                <flux:heading size="lg" class="text-zinc-900!">
                    {{ __('Persoonlijke tijdzone') }}
                </flux:heading>

                <flux:text class="mt-2 text-zinc-900!">
                    {{ __('Selecteer de tijdzone waarin datums en tijdstippen voor jou moeten worden weergegeven.') }}
                </flux:text>
            </div>

            <form wire:submit="updateTimezone"
                x-data
                x-on:submit="$dispatch('timezone-saved-hide')"
                class="w-full space-y-6">

                <flux:field>

                    <flux:label>
                        <span class="flex items-center gap-1">
                            {{ __('Tijdzone') }}
                            <span class="text-red-600">*</span>
                        </span>
                    </flux:label>

                    {{-- Zoekbare tijdzonedropdown --}}
                    <div class="w-full min-w-0 max-w-full" x-data="{
                        search: '',
                        timezones: @js($this->availableTimezones),
                        get filteredTimezones() {
                            const query = this.search.trim().toLowerCase();

                            return this.timezones.filter(timezone =>
                                timezone.toLowerCase().includes(query) ||
                                timezone.replaceAll('_', ' ').toLowerCase().includes(query)
                            );
                        }
                    }">

                        <flux:dropdown position="bottom" align="start" class="block w-full min-w-0 max-w-full">

                            <flux:button type="button" icon-trailing="chevron-down" icon-trailing:class="shrink-0!"
                                aria-label="{{ __('Selecteer een tijdzone') }}" x-on:click="search = ''"
                                class="w-full! min-w-0! max-w-full! overflow-hidden justify-between! [&>span]:min-w-0 [&>span]:flex-1 border-theme-accent-3! bg-brown-5! text-zinc-900! hover:bg-brown-5!">

                                <span x-text="$wire.timezone || @js(__('Selecteer een tijdzone'))"
                                    x-bind:title="$wire.timezone" class="block w-full truncate text-left">
                                </span>

                            </flux:button>

                            <flux:menu class="max-h-80 min-w-64 overflow-y-auto border-theme-accent-3! bg-brown-6!">

                                {{-- Zoekveld --}}
                                <div class="sticky top-0 z-10 bg-brown-6 p-2">

                                    <input type="search" x-model="search" x-on:keydown.stop
                                        placeholder="{{ __('Zoek een tijdzone') }}"
                                        aria-label="{{ __('Zoek een tijdzone') }}"
                                        class="block h-9 w-full rounded-lg border border-theme-accent-3 bg-brown-5 px-3 text-sm text-zinc-900 outline-none focus:border-theme-accent-3 focus:ring-1 focus:ring-theme-accent-3">

                                </div>

                                {{-- Gefilterde tijdzones --}}
                                <template x-for="timezoneOption in filteredTimezones" :key="timezoneOption">

                                    <flux:menu.item as="button" type="button"
                                        class="w-full cursor-pointer text-zinc-900! hover:bg-brown-4! data-focus:bg-brown-4!"
                                        x-on:click="$dispatch('timezone-saved-hide'); $wire.$set('timezone', timezoneOption, false); search = ''">

                                        <span x-text="timezoneOption" class="min-w-0 truncate text-left">
                                        </span>

                                        <span x-show="$wire.timezone === timezoneOption" class="ml-auto shrink-0"
                                            aria-hidden="true">

                                            <flux:icon.check class="size-4" />

                                        </span>

                                    </flux:menu.item>

                                </template>

                                {{-- Geen zoekresultaten --}}
                                <div x-show="filteredTimezones.length === 0" class="px-3 py-2 text-sm text-zinc-600">

                                    {{ __('Geen tijdzones gevonden.') }}

                                </div>

                            </flux:menu>

                        </flux:dropdown>

                    </div>

                    <flux:error name="timezone" />

                </flux:field>

                {{-- Toelichting --}}
                <div class="rounded-lg border border-theme-accent-3 bg-brown-5 p-3 text-sm text-zinc-900">

                    {{ __('Het wijzigen van je persoonlijke tijdzone verandert geen opgeslagen datums of tijdstippen van je verzamelgegevens.') }}

                </div>

                {{-- Tijdzone opslaan --}}
                <div class="flex justify-end">

                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled"
                        wire:target="updateTimezone" data-test="update-timezone-button"
                        class="border-theme-accent-3! bg-brown-1! text-white hover:bg-brown-2!">

                        {{ __('Tijdzone opslaan') }}

                    </flux:button>

                </div>


                {{-- Succesmelding --}}
                <x-forms.success-message event="timezone-saved" />
            </form>

        </div>

        {{-- Account verwijderen --}}
        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif

    </x-pages::settings.layout>
</section>
