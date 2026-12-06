<?php

use App\Actions\Vault\ResetVault;
use App\Actions\Vault\RewrapVaultKey;
use App\Actions\Vault\SetUpVault;
use App\Actions\Vault\UpdateVaultSettings;
use App\Models\Vault;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Settings → Vault (Phase 16, D-081). The browser makes and opens the vault
 * (resources/js/vault); this page only stores what it sends: salts and the
 * vault key, locked. No password, code or key ever reaches these methods.
 */
new #[Title('Vault')] class extends Component {
    /** The stored row as the browser needs it, or null before setup. Never trusted back. */
    #[Locked]
    public ?array $vault = null;

    public int $auto_lock_minutes = 5;

    public string $reset_password = '';

    public function mount(): void
    {
        $this->refreshVault();
    }

    /** @param  array<string, mixed>  $payload */
    public function setUp(array $payload, SetUpVault $setUp): void
    {
        $this->resetValidation();
        $setUp->handle(Auth::user(), $payload);
        $this->refreshVault();
        Flux::toast(__('Your vault is ready.'), variant: 'success');
    }

    /** @param  array<string, mixed>  $payload */
    public function rewrap(array $payload, RewrapVaultKey $rewrap): void
    {
        $this->resetValidation();
        $rewrap->handle(Auth::user(), $payload);
        $this->refreshVault();
        Flux::toast(__('Master password changed.'), variant: 'success');
    }

    public function updatedAutoLockMinutes(UpdateVaultSettings $update): void
    {
        $this->resetValidation();
        $update->handle(Auth::user(), ['auto_lock_minutes' => $this->auto_lock_minutes]);
        $this->refreshVault();
        $this->dispatch('vault-auto-lock', minutes: $this->auto_lock_minutes);
        Flux::toast(__('Saved.'), variant: 'success');
    }

    public function resetVault(ResetVault $reset): void
    {
        $this->resetValidation();

        try {
            $reset->handle(Auth::user(), $this->reset_password);
        } finally {
            $this->reset_password = '';
        }

        $this->refreshVault();
        Flux::modal('reset-vault')->close();
        $this->dispatch('vault-reset');
        Flux::toast(__('Your vault was deleted. You can set up a new one.'));
    }

    private function refreshVault(): void
    {
        $vault = Vault::of(Auth::user());
        $this->vault = $vault?->forBrowser();
        $this->auto_lock_minutes = $vault?->auto_lock_minutes ?? 5;
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Vault') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Vault')" :subheading="__('One master password for your saved passwords and your locked journal')">
        <div class="my-6 w-full space-y-6" x-on:vault-reset.window="$store.vault.lock()" x-on:vault-auto-lock.window="$store.vault.setIdleMinutes($event.detail.minutes)">
            <flux:error name="vault" />

            @if ($vault === null)
                {{-- First-time setup: choose → recovery code → saved. Nothing is stored until the last step. --}}
                <div
                    x-data="{
                        step: 'password',
                        password: '',
                        confirm: '',
                        busy: false,
                        error: '',
                        recoveryCode: '',
                        payload: null,
                        saved: false,
                        min: $store.vault.crypto.MIN_PASSWORD_LENGTH,
                        async create() {
                            this.error = '';
                            if (this.password.length < this.min) { this.error = @js(__('Use at least :min characters.', ['min' => 10])); return; }
                            if (this.password !== this.confirm) { this.error = @js(__('The two passwords don\'t match.')); return; }
                            this.busy = true;
                            try {
                                const made = await $store.vault.crypto.createVault(this.password);
                                this.payload = made.payload;
                                this.recoveryCode = made.recoveryCode;
                                this.password = '';
                                this.confirm = '';
                                this.step = 'code';
                            } finally {
                                this.busy = false;
                            }
                        },
                        download() {
                            const text = @js(__('Synop vault recovery code')) + '\n\n' + this.recoveryCode + '\n';
                            const link = document.createElement('a');
                            link.href = URL.createObjectURL(new Blob([text], { type: 'text/plain' }));
                            link.download = 'synop-recovery-code.txt';
                            link.click();
                            URL.revokeObjectURL(link.href);
                        },
                        async finish() {
                            this.busy = true;
                            try {
                                await $wire.setUp(this.payload);
                            } finally {
                                this.busy = false;
                                this.recoveryCode = '';
                                this.payload = null;
                            }
                        },
                    }"
                    class="space-y-5"
                    data-test="vault-setup"
                >
                    <div x-show="step === 'password'" class="space-y-5">
                        <div class="ink-panel space-y-2 p-4 text-sm">
                            <p class="font-bold">{{ __('How your vault works') }}</p>
                            <ul class="list-disc space-y-1 ps-5 text-muted">
                                <li>{{ __('Your saved passwords are scrambled on this device before they are sent. The server only keeps scrambled text.') }}</li>
                                <li>{{ __('Open it on any phone or computer where you sign in, with the same master password.') }}</li>
                                <li>{{ __('Nobody can reset the master password for you. Keep the recovery code you get next somewhere safe.') }}</li>
                            </ul>
                        </div>

                        <form x-on:submit.prevent="create()" class="space-y-4">
                            <flux:input type="password" x-model="password" :label="__('Master password')" autocomplete="new-password" viewable :description="__('At least 10 characters. Not your login password. A short sentence is easy to remember.')" data-test="vault-new-password" />
                            <flux:input type="password" x-model="confirm" :label="__('Type it again')" autocomplete="new-password" viewable data-test="vault-confirm-password" />

                            <p x-show="error" x-text="error" class="text-sm font-bold text-red-600 dark:text-red-400" role="alert"></p>

                            <flux:button type="submit" variant="primary" x-bind:disabled="busy" :loading="false" data-test="vault-create">
                                <span x-show="! busy">{{ __('Next') }}</span>
                                <span x-show="busy" x-cloak>{{ __('Making your vault…') }}</span>
                            </flux:button>
                        </form>
                    </div>

                    <div x-show="step === 'code'" x-cloak class="space-y-4">
                        <flux:callout icon="key" variant="warning">
                            <flux:callout.heading>{{ __('Your recovery code') }}</flux:callout.heading>
                            <flux:callout.text>{{ __('If you forget your master password, this code is the only way back in. It is shown once. Write it down or save the file somewhere safe, away from this device.') }}</flux:callout.text>
                        </flux:callout>

                        <p class="ink-card p-4 text-center font-mono text-lg font-bold tracking-wider break-all select-all" x-text="recoveryCode" data-test="vault-recovery-code"></p>

                        <div class="flex flex-wrap gap-2">
                            <flux:button icon="arrow-down-tray" x-on:click="download()">{{ __('Save as a file') }}</flux:button>
                            <flux:button icon="clipboard" x-on:click="navigator.clipboard.writeText(recoveryCode)">{{ __('Copy') }}</flux:button>
                        </div>

                        <flux:checkbox x-model="saved" :label="__('I saved my recovery code')" data-test="vault-saved-code" />

                        <flux:button variant="primary" x-on:click="finish()" x-bind:disabled="! saved || busy" :loading="false" data-test="vault-finish">{{ __('Finish') }}</flux:button>
                    </div>
                </div>
            @else
                {{-- Auto-lock --}}
                <div class="ink-card space-y-3 p-4" data-test="vault-auto-lock">
                    <div>
                        <p class="font-bold">{{ __('Lock after') }}</p>
                        <p class="text-sm text-muted">{{ __('With no taps or typing for this long, the vault closes. Closing the tab or logging out always closes it.') }}</p>
                    </div>
                    <div class="ink-segmented" role="group" aria-label="{{ __('Lock after') }}">
                        @foreach (Vault::AUTO_LOCK_CHOICES as $minutes)
                            <button
                                type="button"
                                wire:click="$set('auto_lock_minutes', {{ $minutes }})"
                                aria-pressed="{{ $auto_lock_minutes === $minutes ? 'true' : 'false' }}"
                                class="ink-segment"
                                data-test="auto-lock-{{ $minutes }}"
                            >{{ trans_choice(':count minute|:count minutes', $minutes) }}</button>
                        @endforeach
                    </div>
                    <flux:error name="auto_lock_minutes" />
                </div>

                {{-- Change the master password, with the current one or the recovery code. --}}
                <form
                    x-data="{
                        useCode: false,
                        proof: '',
                        password: '',
                        confirm: '',
                        busy: false,
                        error: '',
                        min: $store.vault.crypto.MIN_PASSWORD_LENGTH,
                        async change() {
                            this.error = '';
                            if (this.password.length < this.min) { this.error = @js(__('Use at least :min characters.', ['min' => 10])); return; }
                            if (this.password !== this.confirm) { this.error = @js(__('The two passwords don\'t match.')); return; }
                            this.busy = true;
                            try {
                                const store = $store.vault;
                                const payload = await store.attempt(() => store.crypto.changePassword($wire.vault, this.proof, this.password, this.useCode));
                                await $wire.rewrap(payload);
                                this.proof = this.password = this.confirm = '';
                            } catch (e) {
                                if (e instanceof $store.vault.crypto.VaultError) {
                                    this.error = e.message.startsWith('Wait') ? e.message : (this.useCode ? @js(__('That recovery code isn\'t right.')) : @js(__('That master password isn\'t right.')));
                                }
                            } finally {
                                this.busy = false;
                            }
                        },
                    }"
                    x-on:submit.prevent="change()"
                    class="ink-card space-y-4 p-4"
                    data-test="vault-change-password"
                >
                    <div>
                        <p class="font-bold">{{ __('Change master password') }}</p>
                        <p class="text-sm text-muted">{{ __('Your saved passwords stay as they are. The recovery code keeps working.') }}</p>
                    </div>

                    <flux:input x-show="! useCode" type="password" x-model="proof" :label="__('Current master password')" autocomplete="current-password" viewable />
                    <flux:input x-show="useCode" x-cloak x-model="proof" :label="__('Recovery code')" autocomplete="off" placeholder="XXXX-XXXX-…" />
                    <button type="button" class="text-sm font-bold underline" x-on:click="useCode = ! useCode; proof = ''" data-test="vault-use-code">
                        <span x-show="! useCode">{{ __('Forgot it? Use your recovery code') }}</span>
                        <span x-show="useCode" x-cloak>{{ __('Use the master password instead') }}</span>
                    </button>

                    <flux:input type="password" x-model="password" :label="__('New master password')" autocomplete="new-password" viewable />
                    <flux:input type="password" x-model="confirm" :label="__('Type it again')" autocomplete="new-password" viewable />

                    <p x-show="error" x-text="error" class="text-sm font-bold text-red-600 dark:text-red-400" role="alert"></p>
                    <flux:error name="wrapped_key" />

                    <flux:button type="submit" variant="primary" :loading="false" x-bind:disabled="busy">
                        <span x-show="! busy">{{ __('Change password') }}</span>
                        <span x-show="busy" x-cloak>{{ __('Working…') }}</span>
                    </flux:button>
                </form>

                {{-- Lost both: start over. --}}
                <div class="ink-card space-y-3 p-4" data-test="vault-reset">
                    <div>
                        <p class="font-bold">{{ __('Lost your master password and recovery code?') }}</p>
                        <p class="text-sm text-muted">{{ __('You can delete the vault and start a new one. Everything inside it is lost for good: nobody, not even the server, can open it.') }}</p>
                    </div>
                    <flux:modal.trigger name="reset-vault">
                        <flux:button variant="danger">{{ __('Delete vault') }}</flux:button>
                    </flux:modal.trigger>
                </div>

                <flux:modal name="reset-vault" class="w-full max-w-md">
                    <form wire:submit="resetVault" class="space-y-5">
                        <div>
                            <flux:heading size="lg">{{ __('Delete your vault?') }}</flux:heading>
                            <flux:text class="mt-2">{{ __('Your saved passwords and locked journal entries will be gone for good. Type your login password to confirm.') }}</flux:text>
                        </div>

                        <flux:input type="password" wire:model="reset_password" :label="__('Login password')" autocomplete="current-password" viewable data-test="vault-reset-password" />
                        <flux:error name="reset_password" />

                        <div class="flex justify-end gap-2">
                            <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                            <flux:button type="submit" variant="danger" data-test="vault-reset-confirm">{{ __('Delete vault') }}</flux:button>
                        </div>
                    </form>
                </flux:modal>
            @endif
        </div>
    </x-pages::settings.layout>
</section>
