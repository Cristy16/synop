{{--
    Bottom navigation on phones (ARCHITECTURE §8, D-052): an ink bar with an
    accent pill behind the current page's icon (Phase 10). The sidebar stays on
    larger screens; settings are in the top-right menu.
--}}
@php
    $items = [
        ['today', 'today', 'sun', __('Today')],
        ['tasks.index', 'tasks.*', 'check-circle', __('Tasks')],
        ['finance.overview', 'finance.*', 'banknotes', __('Money')],
        ['wants.index', 'wants.*', 'gift', __('Wants')],
        ['care.products', 'care.*', 'sparkles', __('Care')],
        ['school.courses', 'school.*', 'academic-cap', __('School')],
    ];
@endphp

<nav
    class="ink-bar fixed inset-x-0 bottom-0 z-30 rounded-t-3xl bg-ink pb-[env(safe-area-inset-bottom)] text-paper lg:hidden"
    aria-label="{{ __('Main') }}"
    data-test="bottom-nav"
>
    <ul class="grid grid-cols-6 px-1 pt-1.5 pb-1">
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
    </ul>
</nav>
