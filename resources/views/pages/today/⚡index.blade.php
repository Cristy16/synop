<?php

use App\Services\CompanionMood;
use App\Services\TaskList;
use App\Support\TaskRow;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The home screen (PRD §2.2). It lays out the ink header with the companion and
 * the sections; each section is its own component in resources/views/components/today,
 * filled by its module.
 */
new #[Title('Today')] class extends Component {
    /**
     * A task was ticked, skipped or reopened: re-render so the header recounts.
     * The sections are their own components and don't re-render with this one.
     */
    #[On('tasks-changed')]
    public function refreshHeader(): void
    {
        //
    }

    /**
     * @return array{left: int, total: int}
     */
    public function taskCounts(): array
    {
        $counted = array_filter(app(TaskList::class)->todayRows(Auth::user()), fn (TaskRow $row) => ! $row->isSkipped());

        return [
            'left' => count(array_filter($counted, fn (TaskRow $row) => ! $row->isDone())),
            'total' => count($counted),
        ];
    }
}; ?>

@php
    $user = auth()->user();
    $counts = $this->taskCounts();
    $summary = match (true) {
        $counts['total'] === 0 => __('Nothing due today.'),
        $counts['left'] === 0 => __('All done for today!'),
        default => trans_choice(':count task left today|:count tasks left today', $counts['left']),
    };
@endphp

<div>
    {{-- Bleeds to the edges of the main area (full width on desktop too), under the phone's ink bar. --}}
    <div class="-mx-6 -mt-6 lg:-mx-8 lg:-mt-8">
        <x-ink-header class="px-6 pt-5 pb-3 pe-36 sm:pe-44 lg:px-8 lg:pt-8 xl:ps-[max(2rem,calc((100%_-_64rem)/2))]">
            <p class="text-sm font-bold opacity-75" data-test="today-date">
                {{ now($user->timezone)->translatedFormat('l, F j') }}
            </p>
            <h1 class="mt-1 text-2xl font-black break-words sm:text-3xl" data-test="today-greeting">
                {{ app(CompanionMood::class)->greeting($user) }}, {{ $user->companionName() }}
            </h1>
            <p class="mt-1 text-sm font-semibold opacity-80" data-test="today-summary">{{ $summary }}</p>

            <x-slot:aside class="end-5 -bottom-6 sm:end-8 lg:end-10">
                {{-- wire:ignore: re-rendering the header must not interrupt a reaction. --}}
                <div wire:ignore class="grid size-28 place-items-center rounded-full border-4 border-ink bg-paper sm:size-32" data-test="today-companion">
                    <x-companion size="lg" class="size-24! sm:size-28!" :label="$user->companionName()" />
                </div>
            </x-slot:aside>
        </x-ink-header>
    </div>

    <div class="mx-auto grid w-full max-w-5xl gap-5 pt-10 lg:grid-cols-2">
        <livewire:today.tasks />
        <livewire:today.personal-care />
        <livewire:today.vitamins />
        <livewire:today.classes />
        <livewire:today.payments-due />
    </div>

    <livewire:finance.record-payment />
</div>
