@props([
    'event',
    'duration' => 5000,
])

<div
    x-data="{
        visible: false,
        message: '',
        timer: null,

        show(message) {
            clearTimeout(this.timer);

            this.message = message;
            this.visible = true;

            this.timer = setTimeout(() => {
                this.hide();
            }, @js((int) $duration));
        },

        hide() {
            clearTimeout(this.timer);

            this.timer = null;
            this.visible = false;
        },

        destroy() {
            clearTimeout(this.timer);
        }
    }"
    x-on:{{ $event }}.window="show($event.detail.message)"
    x-on:{{ $event }}-hide.window="hide()"
    x-show="visible"
    x-cloak
    x-transition:leave.opacity.duration.300ms
    role="status"
    aria-live="polite"
    aria-atomic="true"
    class="mt-6 rounded-lg border border-theme-accent-3 bg-brown-5 p-4 text-zinc-900"
    x-text="message"
></div>
