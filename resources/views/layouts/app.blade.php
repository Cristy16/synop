<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="pb-28 lg:pb-8">
        {{ $slot }}
        <x-install-hint />
    </flux:main>

    <x-bottom-nav />
</x-layouts::app.sidebar>
