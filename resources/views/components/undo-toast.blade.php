{{--
    <x-undo-toast />

    The "Done: Buy milk · Undo" bar after ticking or skipping a task (D-065).
    Listens for the "task-undoable" browser event sent by TicksTasks and, on Undo,
    sends "undo-tick" back to the task list on the page. Hides after 5 seconds.
    Sits above the phone's bottom nav; colours come from the companion palette.
    `above-fab`: on phones, sits higher so it doesn't cover the page's round + button.
--}}
@props(['aboveFab' => false])

<div
    x-data="{
        open: false,
        id: null,
        title: '',
        kind: 'done',
        timer: null,
        show(detail) {
            this.id = detail.id;
            this.title = detail.title;
            this.kind = detail.kind;
            this.open = true;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.open = false, 5000);
        },
        undo() {
            if (this.id !== null) {
                Livewire.dispatch('undo-tick', { id: this.id });
            }
            this.open = false;
        },
    }"
    x-on:task-undoable.window="show($event.detail)"
    x-show="open"
    x-cloak
    x-transition.opacity.duration.200ms
    role="status"
    aria-live="polite"
    @class([
        'fixed inset-x-4 z-40 mx-auto flex max-w-md items-center gap-3 rounded-full bg-ink py-2 ps-5 pe-2 text-sm text-paper shadow-lg lg:bottom-6',
        'bottom-[calc(5.5rem+env(safe-area-inset-bottom))]' => ! $aboveFab,
        'bottom-[calc(9.5rem+env(safe-area-inset-bottom))]' => $aboveFab,
    ])
    data-test="undo-toast"
>
    <span class="min-w-0 flex-1 truncate">
        <span x-text="kind === 'skipped' ? @js(__('Skipped:')) : @js(__('Done:'))"></span>
        <span class="font-bold" x-text="title"></span>
    </span>
    <button
        type="button"
        x-on:click="undo()"
        class="shrink-0 rounded-full bg-companion px-4 py-1.5 text-xs font-extrabold text-ink"
    >{{ __('Undo') }}</button>
    <button type="button" x-on:click="open = false" class="shrink-0 rounded-full p-1.5 opacity-70 hover:opacity-100" aria-label="{{ __('Close') }}">
        <flux:icon name="x-mark" variant="micro" />
    </button>
</div>
