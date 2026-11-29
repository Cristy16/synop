<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @include('partials.companion-attributes')>
    <head>
        @include('partials.head', ['title' => __('Welcome')])
    </head>
    {{-- Public landing page: one calm centered screen with the companion (D-067). --}}
    <body class="flex min-h-dvh flex-col bg-surface pt-[env(safe-area-inset-top)] text-ink antialiased dark:text-paper">
        <header class="mx-auto flex w-full max-w-5xl items-center justify-between gap-4 px-6 py-4">
            <span class="text-lg font-black">{{ config('app.name', 'Synop') }}</span>

            <nav aria-label="{{ __('Account') }}">
                @auth
                    <a href="{{ route('today') }}" class="inline-flex min-h-10 items-center rounded-full bg-companion px-4 text-sm font-extrabold text-ink" data-test="open-app">
                        {{ __('Open Synop') }}
                    </a>
                @else
                    <a href="{{ route('login') }}" class="inline-flex min-h-10 items-center rounded-full px-4 text-sm font-bold hover:bg-ink/5 dark:hover:bg-paper/10">
                        {{ __('Log in') }}
                    </a>
                @endauth
            </nav>
        </header>

        <main class="flex flex-1 flex-col items-center justify-center px-6 py-12 text-center">
            <div class="grid size-28 place-items-center rounded-full border-2 border-ink bg-paper sm:size-32" data-test="landing-companion">
                <x-companion size="xl" class="size-24! sm:size-28!" />
            </div>

            <h1 class="mt-6 text-3xl font-black text-balance sm:text-5xl">{{ __('Your day, all in one place.') }}</h1>
            <p class="mt-3 max-w-md text-base text-muted sm:text-lg">
                {{ __('Tasks, routines, money and school, in one calm place.') }}
            </p>

            @guest
                <div class="mt-8 flex items-center gap-3">
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center rounded-full bg-companion px-6 text-sm font-extrabold text-ink">
                            {{ __('Sign up') }}
                        </a>
                    @endif
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-full px-5 text-sm font-bold hover:bg-ink/5 dark:hover:bg-paper/10">
                        {{ __('Log in') }}
                    </a>
                </div>
            @endguest
        </main>

        <footer class="px-6 pb-6 text-center text-xs text-muted">
            {{ __('Your data is private to you. Works in your browser and installs on your phone.') }}
        </footer>

        @fluxScripts
    </body>
</html>
