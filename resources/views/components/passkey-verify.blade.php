@props([
    'optionsRoute' => 'passkey.login-options',
    'submitRoute' => 'passkey.login',
    'label' => __('Sign in with a passkey'),
    'loadingLabel' => __('Authenticating...'),
    'separator' => __('Or continue with email'),
])

@assets
    @vite('resources/js/passkeys.js')
@endassets

<div x-data="{
    supported: false,
    loading: false,
    error: null,
    errorMessages: {
        notSupported: @js(__('Passkeys are not supported in this browser.')),
        alreadyExists: @js(__('This passkey already exists.')),
        invalidDomain: @js(__('Passkeys cannot be used on this domain.')),
        generic: @js(__('The passkey could not be verified. Please try again.')),
    },
    updateSupport() {
        this.supported = Boolean(window.Passkeys?.isSupported());
    },
    init() {
        this.updateSupport();

        window.addEventListener('passkeys:ready', () => this.updateSupport(), { once: true });
    },
    async verify() {
        this.loading = true;
        this.error = null;
        try {
            const response = await window.Passkeys.verify({
                routes: {
                    options: '{{ route($optionsRoute) }}',
                    submit: '{{ route($submitRoute) }}',
                },
            });
            Livewire.navigate(response.redirect || '/dashboard');
        } catch (e) {
            this.error = window.PasskeyPresentation.resolveError(
                e,
                this.errorMessages
            );
        } finally {
            this.loading = false;
        }
    },
}">
    <template x-if="supported">
        <div>
            <div class="grid gap-2">
                <flux:button variant="outline" icon="finger-print"
                    class="
        w-full
        border-theme-accent-3!
        bg-brown-5!
        text-zinc-900!
        hover:bg-brown-4!
        hover:border-theme-accent-3!
        focus:ring-2!
        focus:ring-theme-accent-3!
        focus:ring-offset-2!
        focus:ring-offset-brown-6!
    "
                    x-on:click="verify()" x-bind:disabled="loading">
                    <span x-show="!loading">{{ $label }}</span>
                    <span x-show="loading" x-cloak>{{ $loadingLabel }}</span>
                </flux:button>
                <p x-show="error" x-text="error" x-cloak class="text-sm text-center text-red-600 dark:text-red-400"></p>
            </div>

            <div class="relative my-6">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-theme-accent-3"></div>
                </div>

                <div class="relative flex justify-center text-xs uppercase">
                    <span class="bg-brown-6 px-2 text-zinc-900">
                        {{ $separator }}
                    </span>
                </div>
            </div>
        </div>
    </template>
</div>
