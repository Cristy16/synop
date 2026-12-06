<?php

use App\Actions\Vault\CreateVaultItem;
use App\Actions\Vault\DeleteVaultItem;
use App\Actions\Vault\UpdateVaultItem;
use App\Models\Vault;
use App\Models\VaultItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Passwords (Phase 16 part C, D-082). Always locked. The browser decrypts and
 * encrypts (resources/js/vault/passwords.js); these methods only move
 * encrypted payloads. They're renderless: the list is drawn by Alpine, so a
 * server re-render would only throw away the decrypted view.
 */
new #[Title('Passwords')] class extends Component {
    /** What the lock screen needs (Vault::forBrowser), or null before setup. */
    #[Locked]
    public ?array $vault = null;

    public function mount(): void
    {
        $this->vault = Vault::of(Auth::user())?->forBrowser();
    }

    /** @return list<array{id: int, payload: string, updated_at: string|null}> */
    #[Renderless]
    public function items(): array
    {
        return VaultItem::query()->orderBy('id')->get()->map->forBrowser()->values()->all();
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function saveNew(string $payload, CreateVaultItem $create): array
    {
        return $this->attempt(fn () => $create->handle(Auth::user(), $payload)->forBrowser());
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function saveChanges(int $id, string $payload, UpdateVaultItem $update): array
    {
        return $this->attempt(fn () => $update->handle(Auth::user(), $id, $payload)->forBrowser());
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function remove(int $id, DeleteVaultItem $delete): array
    {
        return $this->attempt(function () use ($delete, $id) {
            $delete->handle(Auth::user(), $id);

            return ['id' => $id];
        });
    }

    /**
     * Validation problems go back to the browser as a message instead of a
     * re-render. Anything else (404 for someone else's id) is thrown as usual.
     *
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
    $texts = [
        'siteRequired' => __('Give it a name, like the website or app.'),
        'tooLong' => __('One of the fields is too long.'),
        'badUrl' => __('The link must be a web address (http or https).'),
        'saved' => __('Saved.'),
        'deleted' => __('Deleted.'),
        'failed' => __('Couldn\'t save. Try again.'),
        'copyFailed' => __('Couldn\'t copy. Select the text and copy it instead.'),
    ];
@endphp

<div class="ink-page space-y-6" x-data="vaultPasswords(@js($texts))">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('Passwords') }}</flux:heading>
        @if ($vault !== null)
            <div class="flex gap-2" x-show="$store.vault.unlocked" x-cloak>
                <flux:button icon="lock-closed" x-on:click="$store.vault.lock()" data-test="vault-lock-now">{{ __('Lock') }}</flux:button>
                <flux:button variant="primary" icon="plus" x-on:click="openForm()" data-test="add-password">{{ __('Add') }}</flux:button>
            </div>
        @endif
    </div>

    <x-vault-lock :vault="$vault" :what="__('your passwords')" />

    @if ($vault !== null)
        <div x-show="$store.vault.unlocked" x-cloak class="space-y-4" data-test="vault-open">
            <flux:input x-model="query" icon="magnifying-glass" :placeholder="__('Search')" clearable :aria-label="__('Search passwords')" />

            <p x-show="unreadable > 0" x-cloak class="text-sm text-muted" x-text="@js(__(':count saved item could not be opened.')).replace(':count', unreadable)"></p>

            <p x-show="loading" class="text-sm text-muted">{{ __('Opening…') }}</p>

            <div x-show="! loading && items.length === 0" class="ink-card" data-test="empty-state">
                <x-empty-state :message="__('No passwords saved yet. Tap Add to save your first one.')" />
            </div>

            <p x-show="! loading && items.length > 0 && shown.length === 0" x-cloak class="text-sm text-muted">{{ __('Nothing matches your search.') }}</p>

            <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <template x-for="item in shown" :key="item.id">
                    <li>
                        <button type="button" x-on:click="openForm(item)" class="ink-card ink-card-link flex w-full items-center gap-3 p-4 text-start" data-test="password-card">
                            <span class="ink-card-icon text-lg font-black" x-text="initial(item)"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-bold" x-text="item.data.site"></span>
                                <span class="block truncate text-xs text-muted" x-text="item.data.username || '—'"></span>
                            </span>
                            <flux:icon name="chevron-right" variant="micro" class="text-muted" />
                        </button>
                    </li>
                </template>
            </ul>
        </div>

        <flux:modal name="vault-item" class="w-full max-w-md">
            <form x-on:submit.prevent="save()" class="space-y-4" autocomplete="off" novalidate>
                <flux:heading size="lg" x-text="editing === 'new' ? @js(__('Add password')) : @js(__('Edit password'))"></flux:heading>

                <flux:input x-model="form.site" :label="__('Name')" :placeholder="__('e.g. Shopee, Gmail, BPI')" x-bind:maxlength="limits.site" data-test="item-site" />

                <flux:field>
                    <flux:label>{{ __('Username or email') }}</flux:label>
                    <div class="flex gap-2">
                        <flux:input x-model="form.username" x-bind:maxlength="limits.username" autocomplete="off" class="flex-1" data-test="item-username" />
                        <flux:button icon="clipboard" x-on:click="copy(form.username, 'username')" :aria-label="__('Copy username')" />
                    </div>
                    <p x-show="copied === 'username'" x-cloak class="text-xs text-muted">{{ __('Copied. It clears from the clipboard in 30 seconds.') }}</p>
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Password') }}</flux:label>
                    <div class="flex gap-2">
                        <flux:input
                            type="password"
                            x-bind:type="showPassword ? 'text' : 'password'"
                            x-model="form.password"
                            x-bind:maxlength="limits.password"
                            autocomplete="new-password"
                            spellcheck="false"
                            class="min-w-0 flex-1"
                            class:input="font-mono"
                            data-test="item-password"
                        />
                        <flux:button x-on:click="showPassword = ! showPassword" x-bind:aria-pressed="showPassword" :aria-label="__('Show password')">
                            <flux:icon name="eye" variant="micro" x-show="! showPassword" />
                            <flux:icon name="eye-slash" variant="micro" x-show="showPassword" x-cloak />
                        </flux:button>
                        <flux:button icon="clipboard" x-on:click="copy(form.password, 'password')" :aria-label="__('Copy password')" data-test="copy-password" />
                    </div>
                    <p x-show="copied === 'password'" x-cloak class="text-xs text-muted">{{ __('Copied. It clears from the clipboard in 30 seconds.') }}</p>
                    <button type="button" class="mt-1 text-sm font-bold underline" x-on:click="showMaker = ! showMaker" data-test="toggle-maker">{{ __('Make a strong password') }}</button>
                </flux:field>

                <div x-show="showMaker" x-cloak class="ink-panel space-y-3 p-4" data-test="password-maker">
                    <div class="flex items-center gap-3">
                        <label for="maker-length" class="text-sm font-bold">{{ __('Length') }}</label>
                        <input id="maker-length" type="range" min="8" max="64" x-model.number="maker.length" class="flex-1 accent-[var(--c-accent)]">
                        <span class="w-8 text-end text-sm font-bold tabular-nums" x-text="maker.length"></span>
                    </div>
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Include') }}">
                        @foreach (['lower' => 'abc', 'upper' => 'ABC', 'digits' => '123', 'symbols' => '#$&'] as $group => $label)
                            <button type="button" class="ink-choice" x-bind:class="{ 'is-on': maker.{{ $group }} }" x-bind:aria-pressed="maker.{{ $group }}" x-on:click="maker.{{ $group }} = ! maker.{{ $group }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <flux:button icon="sparkles" x-on:click="makePassword()" data-test="make-password">{{ __('Make one') }}</flux:button>
                </div>

                <flux:field>
                    <flux:label>{{ __('Website link') }}</flux:label>
                    <div class="flex gap-2">
                        <flux:input x-model="form.url" type="text" inputmode="url" autocapitalize="off" spellcheck="false" x-bind:maxlength="limits.url" :placeholder="__('https://…')" class="flex-1" data-test="item-url" />
                        <template x-if="link()">
                            <a x-bind:href="link()" target="_blank" rel="noopener noreferrer" class="ink-card-icon" aria-label="{{ __('Open link') }}">
                                <flux:icon name="arrow-top-right-on-square" />
                            </a>
                        </template>
                    </div>
                </flux:field>

                <flux:textarea x-model="form.notes" :label="__('Notes')" rows="3" x-bind:maxlength="limits.notes" :placeholder="__('Security questions, a PIN hint…')" data-test="item-notes" />

                <p x-show="error" x-text="error" class="text-sm font-bold text-red-600 dark:text-red-400" role="status"></p>

                <div class="flex items-center justify-between gap-2">
                    <div>
                        <template x-if="editing !== 'new'">
                            <div>
                                <flux:button variant="ghost" x-show="! confirmDelete" x-on:click="confirmDelete = true" data-test="delete-password">{{ __('Delete') }}</flux:button>
                                <flux:button variant="danger" x-show="confirmDelete" x-cloak x-on:click="remove()" x-bind:disabled="busy" :loading="false" data-test="confirm-delete-password">{{ __('Delete for good') }}</flux:button>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" x-bind:disabled="busy" :loading="false" data-test="save-password">{{ __('Save') }}</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
