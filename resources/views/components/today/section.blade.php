{{--
    The card every Today section uses, so they all look alike: an outlined,
    rounded card with a round icon, a pill summary and a pill link (Phase 10).
    Pass content in the slot; with an empty slot the companion shows with the
    `empty` message instead.
--}}
@props([
    'title',
    'icon',
    'summary' => null,
    'empty' => null,
    'link' => null,
    'linkLabel' => null,
])

<section {{ $attributes->class('overflow-hidden rounded-3xl border-2 border-ink/85 bg-card dark:border-line') }}>
    <header class="flex items-center gap-3 px-4 pt-4 pb-2">
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-accent-soft text-ink dark:text-paper">
            <flux:icon :name="$icon" variant="mini" />
        </span>
        <flux:heading level="2" class="flex-1 text-base! font-black!">{{ $title }}</flux:heading>
        @if ($summary)
            <span class="rounded-full bg-accent-soft px-2.5 py-0.5 text-xs font-bold tabular-nums" data-test="section-summary">{{ $summary }}</span>
        @endif
    </header>

    @if (! $slot->hasActualContent())
        <div class="flex flex-col items-center gap-2 px-4 pt-2 pb-6 text-center" data-test="section-empty">
            <span class="grid size-16 place-items-center rounded-full border-2 border-ink bg-paper dark:border-paper">
                <x-companion size="sm" :reacts="false" />
            </span>
            <p class="text-sm text-muted">{{ $empty }}</p>
        </div>
    @else
        {{ $slot }}
    @endif

    @if ($link)
        <footer class="px-4 pt-1 pb-4">
            <a href="{{ $link }}" wire:navigate class="inline-flex min-h-9 items-center rounded-full border-2 border-line px-3.5 text-xs font-bold hover:border-ink hover:bg-accent-soft dark:hover:border-paper">
                {{ $linkLabel }}
            </a>
        </footer>
    @endif
</section>
