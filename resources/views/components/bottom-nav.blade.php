{{--
    Bottom navigation on phones (ARCHITECTURE §8, D-052, D-080): an ink bar
    with five buttons. Today, Tasks, Money and School go straight to their
    page; "More" opens a sheet with the other modules. An accent pill sits
    behind the current page's icon (Phase 10); "More" gets the pill when one
    of its modules is open. The sidebar stays on larger screens.
--}}
@php
    $items = [
        ['today', 'today', 'sun', __('Today')],
        ['tasks.index', 'tasks.*', 'check-circle', __('Tasks')],
        ['finance.overview', 'finance.*', 'banknotes', __('Money')],
        ['school.courses', 'school.*', 'academic-cap', __('School')],
    ];

    // Modules behind "More". A module shows once its route exists (Journal
    // and Passwords arrive later in Phase 16).
    $more = collect([
        ['wants.index', 'wants.*', 'gift', __('Wants')],
        ['care.products', 'care.*', 'sparkles', __('Care')],
        ['journal.index', 'journal.*', 'book-open', __('Journal')],
        ['vault.index', 'vault.*', 'lock-closed', __('Passwords')],
    ])->filter(fn (array $item) => Route::has($item[0]));

    $moreActive = $more->contains(fn (array $item) => request()->routeIs($item[1]));
@endphp

<nav
    class="ink-bar fixed inset-x-0 bottom-0 z-30 rounded-t-3xl bg-ink pb-[env(safe-area-inset-bottom)] text-paper lg:hidden"
    aria-label="{{ __('Main') }}"
    data-test="bottom-nav"
>
    <ul class="grid grid-cols-5 px-1 pt-1.5 pb-1">
        @foreach ($items as [$route, $pattern, $icon, $label])
            @php $active = request()->routeIs($pattern); @endphp
            <li>
                <a
                    href="{{ route($route) }}"
                    wire:navigate
                    @if ($active) aria-current="page" @endif
                    @class([
                        'flex min-h-14 flex-col items-center justify-center gap-1 rounded-2xl text-[11px] font-bold',
                        'text-paper' => $active,
                        'text-paper/70 hover:text-paper' => ! $active,
                    ])
                >
                    <span @class([
                        'grid h-7 w-12 place-items-center rounded-full',
                        'bg-companion text-ink' => $active,
                    ]) @if ($active) data-test="nav-active-pill" @endif>
                        <flux:icon :name="$icon" :variant="$active ? 'solid' : 'outline'" class="size-5" />
                    </span>
                    <span>{{ $label }}</span>
                </a>
            </li>
        @endforeach

        <li>
            <flux:modal.trigger name="more-modules">
                <button
                    type="button"
                    @if ($moreActive) aria-current="page" @endif
                    aria-haspopup="dialog"
                    @class([
                        'flex min-h-14 w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl text-[11px] font-bold',
                        'text-paper' => $moreActive,
                        'text-paper/70 hover:text-paper' => ! $moreActive,
                    ])
                    data-test="nav-more"
                >
                    <span @class([
                        'grid h-7 w-12 place-items-center rounded-full',
                        'bg-companion text-ink' => $moreActive,
                    ]) @if ($moreActive) data-test="nav-active-pill" @endif>
                        <flux:icon name="squares-2x2" :variant="$moreActive ? 'solid' : 'outline'" class="size-5" />
                    </span>
                    <span>{{ __('More') }}</span>
                </button>
            </flux:modal.trigger>
        </li>
    </ul>
</nav>

<flux:modal name="more-modules" variant="flyout" position="bottom" class="rounded-t-3xl pb-[calc(2rem+env(safe-area-inset-bottom))] lg:hidden" data-test="more-sheet">
    <div class="space-y-4">
        <flux:heading size="lg">{{ __('More') }}</flux:heading>

        <ul class="grid grid-cols-2 gap-3">
            @foreach ($more as [$route, $pattern, $icon, $label])
                @php $active = request()->routeIs($pattern); @endphp
                <li>
                    <a
                        href="{{ route($route) }}"
                        wire:navigate
                        x-on:click="$flux.modal('more-modules').close()"
                        @if ($active) aria-current="page" @endif
                        class="ink-card ink-card-link flex items-center gap-3 p-3 font-bold"
                        data-test="more-{{ Str::before($route, '.') }}"
                    >
                        <span @class(['ink-card-icon', '!bg-companion !text-ink' => $active])>
                            <flux:icon :name="$icon" :variant="$active ? 'solid' : 'outline'" />
                        </span>
                        <span>{{ $label }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</flux:modal>
