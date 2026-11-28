<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @include('partials.companion-attributes')>
    <head>
        @include('partials.head', ['title' => __('Welcome')])
    </head>
    {{-- Public landing page (Phase 10): the ink-blob look in the cat palette for guests. --}}
    <body class="min-h-screen bg-surface text-ink antialiased dark:text-paper">
        <x-ink-header class="pt-[env(safe-area-inset-top)]">
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-6 py-4">
                <span class="text-xl font-black">{{ config('app.name', 'Synop') }}</span>

                <nav class="flex items-center gap-2" aria-label="{{ __('Account') }}">
                    @auth
                        <a href="{{ route('today') }}" class="inline-flex min-h-10 items-center rounded-full bg-companion px-4 text-sm font-extrabold text-ink" data-test="open-app">
                            {{ __('Open Synop') }}
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="inline-flex min-h-10 items-center rounded-full px-4 text-sm font-bold text-paper hover:bg-paper/10">
                            {{ __('Log in') }}
                        </a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="inline-flex min-h-10 items-center rounded-full bg-companion px-4 text-sm font-extrabold text-ink">
                                {{ __('Sign up') }}
                            </a>
                        @endif
                    @endauth
                </nav>
            </div>

            <div class="mx-auto grid max-w-5xl gap-6 px-6 pt-6 pb-8 sm:grid-cols-[1fr_auto] sm:items-center sm:pb-12">
                <div>
                    <h1 class="text-3xl font-black text-balance sm:text-5xl">{{ __('Your day, all in one place.') }}</h1>
                    <p class="mt-3 max-w-prose text-base opacity-85 sm:text-lg">
                        {{ __('Tasks, skincare routines, money and school, with a little companion who cheers you on.') }}
                    </p>
                </div>
                <div class="mx-auto grid size-36 place-items-center rounded-full border-4 border-ink bg-paper sm:size-48" data-test="landing-companion">
                    <x-companion size="xl" class="size-32! sm:size-44!" />
                </div>
            </div>
        </x-ink-header>

        <main class="mx-auto max-w-5xl px-6 pt-8 pb-16">
            @php
                $modules = [
                    ['sun', __('Today'), __('One screen for what is happening today: tasks, routines, classes and payments due.')],
                    ['sparkles', __('Personal Care'), __('Your skincare, makeup and vitamins, AM and PM routines, and what you spend.')],
                    ['banknotes', __('Finance'), __('Accounts, balances, who owes whom, and a wants list with honest advice.')],
                    ['academic-cap', __('School'), __('Semesters, courses, your class schedule and every deadline.')],
                ];
            @endphp

            <ul class="grid gap-4 sm:grid-cols-2">
                @foreach ($modules as [$icon, $title, $text])
                    <li class="rounded-3xl border-2 border-ink/85 bg-card p-5 dark:border-line">
                        <span class="grid size-10 place-items-center rounded-full bg-accent-soft text-ink dark:text-paper">
                            <flux:icon :name="$icon" variant="mini" />
                        </span>
                        <h2 class="mt-3 text-lg font-black">{{ $title }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ $text }}</p>
                    </li>
                @endforeach
            </ul>

            <p class="mt-8 text-center text-sm text-muted">
                {{ __('Your data is private to you. Works in your browser and installs on your phone.') }}
            </p>
        </main>

        @fluxScripts
    </body>
</html>
