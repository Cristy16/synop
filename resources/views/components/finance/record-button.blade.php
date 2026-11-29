{{--
    <x-finance.record-button />

    The round + button on every Finance page (D-069) and the Record window it opens.
    Sits above the phone's bottom nav, in the same spot as the Tasks + button.
--}}
<button
    type="button"
    x-on:click="Livewire.dispatch('record-transaction')"
    class="fixed end-4 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-30 grid size-14 place-items-center rounded-full border-2 border-ink bg-companion text-ink shadow-lg transition hover:scale-105 lg:end-8 lg:bottom-8"
    aria-label="{{ __('Record a transaction') }}"
    data-test="record-fab"
>
    <flux:icon name="plus" class="size-7" />
</button>

<livewire:finance.record-transaction />
