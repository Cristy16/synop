{{--
    <x-companion.preview :companion="$this->selected" :name="$companion_name" />

    A small sample screen in the chosen companion's colours (ink header, the
    companion, an accent button), so the user sees the theme before saving.
--}}
@props(['companion', 'name' => ''])

@php($displayName = trim((string) $name) !== '' ? trim((string) $name) : $companion->defaultName())

<div
    {{ $attributes->class('overflow-hidden rounded-3xl border border-line bg-surface text-ink dark:text-paper') }}
    data-companion="{{ $companion->value }}"
    style="{{ $companion->cssVariables() }}"
    data-test="companion-preview"
>
    <x-ink-header class="px-5 pt-5 pb-2 pe-28">
        <p class="text-xs font-bold opacity-75">{{ __('Preview') }}</p>
        <p class="mt-1 text-lg font-black break-words" data-test="preview-greeting">{{ __('Hi, I\'m :name!', ['name' => $displayName]) }}</p>
        <p class="text-xs opacity-80">{{ $companion->blurb() }}</p>
    </x-ink-header>

    <div class="relative px-5 pb-5">
        <div class="absolute -top-20 end-4 grid size-24 place-items-center rounded-full border-3 border-ink bg-paper">
            <x-companion :type="$companion" :label="$displayName" size="md" wire:key="preview-{{ $companion->value }}" />
        </div>

        <div class="flex flex-wrap gap-2 pt-2">
            <span class="rounded-full bg-ink px-3 py-1 text-xs font-bold text-paper">{{ __('Today') }}</span>
            <span class="rounded-full border border-line px-3 py-1 text-xs font-bold">{{ __('Tasks') }}</span>
            <span class="rounded-full bg-companion px-3 py-1 text-xs font-bold text-ink">{{ __('Done!') }}</span>
        </div>
    </div>
</div>
