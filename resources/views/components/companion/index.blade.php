{{--
    <x-companion :type="$companion" mood="idle" size="md" />

    The user's companion character as inline SVG (Phase 10). Every colour comes
    from the companion CSS variables, so it always matches the current palette.
    - type: a Companion case or its value; defaults to the logged-in user's.
    - mood: idle | happy | cheer | sleepy (anything else shows idle). Left out, it
      follows the time of day for the logged-in user (sleepy 22:00–05:59, CompanionMood).
    - size: xs | sm | md | lg | xl.
    - label: optional accessible name (e.g. the companion's own name).
    - reacts: false for small decorative ones (empty states) so only the main one reacts.

    It listens for a "companion-react" browser event, e.g. from Livewire:
    $this->dispatch('companion-react', mood: 'cheer'), and plays happy or cheer
    for about two seconds before going back to its own mood.
--}}
@props([
    'type' => null,
    'mood' => null,
    'size' => 'md',
    'label' => null,
    'reacts' => true,
])

@php
    $companion = $type instanceof \App\Enums\Companion
        ? $type
        : (\App\Enums\Companion::tryFrom((string) $type) ?? \App\Enums\Companion::current());

    $user = auth()->user();
    $mood ??= $user instanceof \App\Models\User ? app(\App\Services\CompanionMood::class)->ambient($user) : 'idle';
    $mood = in_array($mood, ['idle', 'happy', 'cheer', 'sleepy'], true) ? $mood : 'idle';

    $sizeClass = match ($size) {
        'xs' => 'size-8',
        'sm' => 'size-12',
        'lg' => 'size-32',
        'xl' => 'size-44',
        default => 'size-20',
    };
@endphp

<span
    {{ $attributes->class(['companion inline-block shrink-0', $sizeClass]) }}
    data-companion-type="{{ $companion->value }}"
    data-mood="{{ $mood }}"
    x-data="{
        mood: @js($mood),
        reaction: null,
        timer: null,
        react(detail) {
            const mood = typeof detail === 'string' ? detail : detail?.mood;
            if (mood !== 'happy' && mood !== 'cheer') return;
            this.reaction = null;
            clearTimeout(this.timer);
            this.$nextTick(() => {
                this.reaction = mood;
                this.timer = setTimeout(() => { this.reaction = null; }, mood === 'cheer' ? 2600 : 1800);
            });
        },
    }"
    x-bind:data-mood="reaction ?? mood"
    @if ($reacts) x-on:companion-react.window="react($event.detail)" @endif
    role="img"
    aria-label="{{ $label ?? $companion->label() }}"
>
    <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
        <g class="c-bob">
            <g class="c-breathe">
                @include('components.companion.body.'.$companion->value)
            </g>
        </g>
        @include('components.companion.extras')
    </svg>
</span>
