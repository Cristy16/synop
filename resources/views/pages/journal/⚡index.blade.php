<?php

use App\Actions\Journal\CreateJournalEntry;
use App\Actions\Journal\DeleteJournalEntry;
use App\Actions\Journal\UpdateJournalEntry;
use App\Enums\Mood;
use App\Models\JournalEntry;
use App\Models\Vault;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Journal (Phase 16 part D, D-084). Opens like any page while "Lock journal"
 * is off; behind the master password while it's on. The list is drawn by
 * Alpine (resources/js/vault/journal.js), one month at a time; these methods
 * only move entries, plain or encrypted, and are renderless.
 */
new #[Title('Journal')] class extends Component {
    #[Locked]
    public ?array $vault = null;

    #[Locked]
    public bool $locked = false;

    #[Locked]
    public string $today = '';

    public function mount(): void
    {
        $user = Auth::user();
        $vault = Vault::of($user);
        $this->vault = $vault?->forBrowser();
        $this->locked = $vault?->journal_locked ?? false;
        $this->today = now($user->timezone)->toDateString();
    }

    /**
     * One month's entries ("2026-12"), newest first.
     *
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function entries(string $month): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return [];
        }

        $start = CarbonImmutable::createFromFormat('!Y-m', $month);

        return JournalEntry::query()
            ->whereBetween('entry_on', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderByDesc('entry_on')
            ->orderByDesc('id')
            ->get()
            ->map->forBrowser()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    #[Renderless]
    public function saveNew(array $input, CreateJournalEntry $create): array
    {
        return $this->attempt(fn () => $create->handle(Auth::user(), $input)->forBrowser());
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    #[Renderless]
    public function saveChanges(int $id, array $input, UpdateJournalEntry $update): array
    {
        return $this->attempt(fn () => $update->handle(Auth::user(), $id, $input)->forBrowser());
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function remove(int $id, DeleteJournalEntry $delete): array
    {
        return $this->attempt(function () use ($delete, $id) {
            $delete->handle(Auth::user(), $id);

            return ['id' => $id];
        });
    }

    /**
     * @param  \Closure(): array<string, mixed>  $action
     * @return array<string, mixed>
     */
    private function attempt(\Closure $action): array
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }
    }
}; ?>

@php
    $config = [
        'month' => substr($today, 0, 7),
        'today' => $today,
        'locked' => $locked,
        'hasVault' => $vault !== null,
        'moods' => Mood::choices(),
        'texts' => [
            'bodyRequired' => __('Write something first.'),
            'tooLong' => __('The title or the entry is too long.'),
            'badDate' => __('Pick a day up to today.'),
            'saved' => __('Saved.'),
            'deleted' => __('Deleted.'),
            'failed' => __('Couldn\'t save. Try again.'),
        ],
    ];
@endphp

<div class="ink-page space-y-6" x-data="vaultJournal(@js($config))">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <flux:heading size="xl" level="1">{{ __('Journal') }}</flux:heading>
            @if ($locked)
                <flux:icon name="lock-closed" class="text-muted" :aria-label="__('Locked journal')" data-test="journal-locked-icon" />
            @endif
        </div>
        <div class="flex gap-2" x-show="! blocked">
            <template x-if="needsVault">
                <flux:button icon="lock-closed" x-on:click="$store.vault.lock()">{{ __('Lock') }}</flux:button>
            </template>
            <flux:button variant="primary" icon="plus" x-on:click="openForm()" data-test="add-entry">{{ __('Write') }}</flux:button>
        </div>
    </div>

    @if ($vault !== null)
        <div x-show="blocked" x-cloak>
            <x-vault-lock :vault="$vault" :what="__('your journal')" />
        </div>
    @endif

    <div x-show="! blocked" class="space-y-4" data-test="journal-open">
        <div class="flex items-center justify-between gap-2">
            <flux:button variant="ghost" icon="chevron-left" x-on:click="changeMonth(-1)" :aria-label="__('Previous month')" data-test="month-prev" />
            <p class="font-extrabold" x-text="monthLabel" data-test="month-label"></p>
            <flux:button variant="ghost" icon="chevron-right" x-on:click="changeMonth(1)" x-bind:disabled="isCurrentMonth" :aria-label="__('Next month')" data-test="month-next" />
        </div>

        <p x-show="unreadable > 0" x-cloak class="text-sm text-muted" x-text="@js(__(':count entry could not be opened.')).replace(':count', unreadable)"></p>
        <p x-show="loading" class="text-sm text-muted">{{ __('Opening…') }}</p>

        <div x-show="! loading && entries.length === 0" class="ink-card" data-test="empty-state">
            <x-empty-state :message="__('Nothing written this month. Tap Write to start.')" />
        </div>

        <template x-for="group in days" :key="group.day">
            <section class="space-y-2">
                <h2 class="ink-eyebrow" x-text="dayLabel(group.day)"></h2>
                <ul class="space-y-3">
                    <template x-for="entry in group.entries" :key="entry.id">
                        <li>
                            <button type="button" x-on:click="openForm(entry)" class="ink-card ink-card-link flex w-full items-start gap-3 p-4 text-start" data-test="journal-card">
                                <span class="ink-card-icon text-xl" x-text="face(entry.mood) || '✎'" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-bold" x-show="entry.title" x-text="entry.title"></span>
                                    <span class="line-clamp-3 text-sm whitespace-pre-line text-muted" x-text="entry.body"></span>
                                </span>
                            </button>
                        </li>
                    </template>
                </ul>
            </section>
        </template>
    </div>

    <flux:modal name="journal-entry" class="w-full max-w-lg">
        <form x-on:submit.prevent="save()" class="space-y-4" novalidate>
            <flux:heading size="lg" x-text="editing === 'new' ? @js(__('New entry')) : @js(__('Edit entry'))"></flux:heading>

            <flux:input type="date" x-model="entryOn" x-bind:max="today" :label="__('Day')" data-test="entry-date" />

            <div>
                <p class="mb-2 text-sm font-bold">{{ __('Mood') }} <span class="font-medium text-muted">{{ __('(optional)') }}</span></p>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Mood') }}">
                    <template x-for="mood in moods" :key="mood.value">
                        <button type="button" class="ink-choice" x-bind:class="{ 'is-on': form.mood === mood.value }" x-bind:aria-pressed="form.mood === mood.value" x-on:click="pickMood(mood.value)" x-bind:data-test="'mood-' + mood.value">
                            <span x-text="mood.face" aria-hidden="true"></span>
                            <span x-text="mood.label"></span>
                        </button>
                    </template>
                </div>
            </div>

            <flux:input x-model="form.title" :label="__('Title')" :placeholder="__('Optional')" x-bind:maxlength="limits.title" data-test="entry-title" />

            <flux:textarea x-model="form.body" :label="__('Entry')" rows="10" x-bind:maxlength="limits.body" :placeholder="__('How was your day?')" data-test="entry-body" />

            <p x-show="error" x-text="error" class="text-sm font-bold text-red-600 dark:text-red-400" role="status"></p>

            <div class="flex items-center justify-between gap-2">
                <div>
                    <template x-if="editing !== 'new'">
                        <div>
                            <flux:button variant="ghost" x-show="! confirmDelete" x-on:click="confirmDelete = true" data-test="delete-entry">{{ __('Delete') }}</flux:button>
                            <flux:button variant="danger" x-show="confirmDelete" x-cloak x-on:click="remove()" x-bind:disabled="busy" :loading="false" data-test="confirm-delete-entry">{{ __('Delete for good') }}</flux:button>
                        </div>
                    </template>
                </div>
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" x-bind:disabled="busy" :loading="false" data-test="save-entry">{{ __('Save') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
