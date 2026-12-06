<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @include('partials.companion-attributes')>
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface text-ink antialiased dark:text-paper">
        {{-- Desktop: ink panel with an accent pill on the current page (Phase 10). Phones use the bottom nav. --}}
        <flux:sidebar sticky collapsible="mobile" class="ink-sidebar">
            <flux:sidebar.header>
                <a href="{{ route('today') }}" wire:navigate class="flex min-w-0 items-center gap-2 rounded-full px-1 text-lg font-black text-paper" data-test="sidebar-brand">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-paper">
                        <x-companion size="xs" :label="auth()->user()->companionName()" />
                    </span>
                    <span class="truncate">{{ config('app.name', 'Synop') }}</span>
                </a>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav class="mt-4">
                <flux:sidebar.item icon="sun" :href="route('today')" :current="request()->routeIs('today')" wire:navigate>
                    {{ __('Today') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="check-circle" :href="route('tasks.index')" :current="request()->routeIs('tasks.*')" wire:navigate>
                    {{ __('Tasks') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="banknotes" :href="route('finance.overview')" :current="request()->routeIs('finance.*')" wire:navigate>
                    {{ __('Finance') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="sparkles" :href="route('care.products')" :current="request()->routeIs('care.*')" wire:navigate>
                    {{ __('Personal Care') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="academic-cap" :href="route('school.courses')" :current="request()->routeIs('school.*')" wire:navigate>
                    {{ __('School') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="gift" :href="route('wants.index')" :current="request()->routeIs('wants.*')" wire:navigate>
                    {{ __('Wants') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="book-open" :href="route('journal.index')" :current="request()->routeIs('journal.*')" wire:navigate>
                    {{ __('Journal') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="lock-closed" :href="route('vault.index')" :current="request()->routeIs('vault.*')" wire:navigate>
                    {{ __('Passwords') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        {{-- Phones: an ink bar with the app name and the user menu. --}}
        <header class="ink-bar sticky top-0 z-30 [grid-area:header] bg-ink pt-[env(safe-area-inset-top)] text-paper lg:hidden" data-test="mobile-bar">
            <div class="flex h-14 items-center gap-3 px-4">
                <a href="{{ route('today') }}" wire:navigate class="flex min-w-0 items-center gap-2 rounded-full text-lg font-black">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-paper">
                        <x-companion size="xs" :label="auth()->user()->companionName()" />
                    </span>
                    <span class="truncate">{{ config('app.name', 'Synop') }}</span>
                </a>

                <flux:spacer />

                <flux:dropdown position="bottom" align="end">
                    <button type="button" class="grid size-10 place-items-center rounded-full bg-companion text-sm font-extrabold text-ink" aria-label="{{ __('Account menu') }}" data-test="mobile-user-menu">
                        {{ auth()->user()->initials() }}
                    </button>

                    <flux:menu>
                        <div class="grid px-2 py-1.5 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                            <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                        </div>

                        <flux:menu.separator />

                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>

                        <flux:menu.separator />

                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item
                                as="button"
                                type="submit"
                                icon="arrow-right-start-on-rectangle"
                                class="w-full cursor-pointer"
                                data-test="logout-button"
                            >
                                {{ __('Log out') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
