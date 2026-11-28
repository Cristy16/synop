<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @include('partials.companion-attributes')>
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface text-ink antialiased dark:text-paper">
        {{-- Ink band with a drip, two soft accent blobs, then the card (Phase 10). Guests get the cat. --}}
        <div class="relative min-h-svh overflow-hidden">
            <div class="pointer-events-none absolute inset-x-0 top-0" aria-hidden="true">
                <div class="h-40 bg-ink pt-[env(safe-area-inset-top)] sm:h-48"></div>
                <x-ink-drip class="h-10!" />
            </div>
            <svg class="pointer-events-none absolute -bottom-24 -start-24 size-80 fill-companion opacity-50 dark:opacity-15" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
                <path d="M44 32 C78 4 140 12 170 48 C198 82 190 140 154 168 C118 196 58 192 28 158 C-2 124 10 60 44 32 Z" />
            </svg>
            <svg class="pointer-events-none absolute -end-16 top-56 size-48 fill-accent-soft dark:opacity-40" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
                <path d="M60 20 C100 0 170 20 184 70 C198 120 160 184 104 186 C48 188 6 140 12 90 C16 54 30 34 60 20 Z" />
            </svg>

            <div class="relative mx-auto flex w-full max-w-md flex-col items-center px-6 pt-[calc(env(safe-area-inset-top)+1.5rem)] pb-10">
                <a href="{{ route('home') }}" class="text-2xl font-black text-paper" wire:navigate>
                    {{ config('app.name', 'Synop') }}
                </a>

                <div class="mt-4 grid size-32 place-items-center rounded-full border-4 border-ink bg-paper" data-test="auth-companion">
                    <x-companion size="lg" />
                </div>

                <div class="mt-5 flex w-full flex-col gap-6 rounded-3xl border-2 border-ink/85 bg-card p-6 shadow-sm dark:border-line">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
