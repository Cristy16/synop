{{--
    <x-companion.picker :selected="$this->selected" />

    The six companions as buttons, each in its own colours. Clicking one calls
    pick('<value>') on the Livewire page it sits in.
--}}
@props(['selected'])

<div {{ $attributes->class('grid grid-cols-2 gap-3 sm:grid-cols-3') }} role="group" aria-label="{{ __('Companions') }}">
    @foreach (\App\Enums\Companion::cases() as $option)
        <button
            type="button"
            wire:click="pick('{{ $option->value }}')"
            {{-- The key changes with the selection so Livewire redraws the button: the companion's
                 mood lives in Alpine and wouldn't update in place. --}}
            wire:key="pick-{{ $option->value }}-{{ $option === $selected ? 'on' : 'off' }}"
            data-companion="{{ $option->value }}"
            style="{{ $option->cssVariables() }}"
            aria-pressed="{{ $option === $selected ? 'true' : 'false' }}"
            data-test="pick-{{ $option->value }}"
            @class([
                'flex flex-col items-center gap-1 rounded-3xl border-2 bg-paper p-3 text-ink transition',
                'border-ink ring-2 ring-ink' => $option === $selected,
                'border-line hover:border-ink' => $option !== $selected,
            ])
        >
            <x-companion :type="$option" size="md" mood="{{ $option === $selected ? 'happy' : 'idle' }}" />
            <span class="text-sm font-extrabold">{{ $option->label() }}</span>
        </button>
    @endforeach
</div>
