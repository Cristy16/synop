{{--
    <x-vault-lock :vault="$vault" :what="__('your passwords')" />

    The lock screen for anything inside the vault (D-082). Shown while
    $store.vault is locked. `vault` is Vault::forBrowser() or null (no vault
    yet: point to Settings → Vault). The master password never leaves the browser.
--}}
@props(['vault', 'what'])

@if ($vault === null)
    <div {{ $attributes->class('ink-card') }} data-test="vault-not-set-up">
        <x-empty-state :message="__('Set up your vault first. One master password will protect :what.', ['what' => $what])">
            <flux:button variant="primary" icon="lock-closed" :href="route('vault-settings.edit')" wire:navigate>{{ __('Set up vault') }}</flux:button>
        </x-empty-state>
    </div>
@else
    <form
        x-show="! $store.vault.unlocked"
        x-data="{
            password: '',
            busy: false,
            error: '',
            async unlock() {
                if (this.password === '') return;
                this.error = '';
                this.busy = true;
                try {
                    await $store.vault.unlock(@js($vault), this.password);
                    this.password = '';
                } catch (e) {
                    this.error = e.message.startsWith('Wait') ? e.message : @js(__('That master password isn\'t right.'));
                } finally {
                    this.busy = false;
                }
            },
        }"
        x-on:submit.prevent="unlock()"
        {{ $attributes->class('ink-card mx-auto max-w-md space-y-4 p-6 text-center') }}
        data-test="vault-lock"
    >
        <span class="ink-card-icon mx-auto"><flux:icon name="lock-closed" /></span>
        <div>
            <flux:heading size="lg">{{ __('Locked') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Type your master password to open :what.', ['what' => $what]) }}</flux:text>
        </div>

        <flux:input type="password" x-model="password" :label="__('Master password')" autocomplete="current-password" viewable class="text-start" data-test="vault-unlock-password" />

        <p x-show="error" x-text="error" class="text-sm font-bold text-red-600 dark:text-red-400" role="status"></p>

        <flux:button type="submit" variant="primary" class="w-full" x-bind:disabled="busy || password === ''" :loading="false" data-test="vault-unlock">
            <span x-show="! busy">{{ __('Unlock') }}</span>
            <span x-show="busy" x-cloak>{{ __('Opening…') }}</span>
        </flux:button>

        <flux:link :href="route('vault-settings.edit')" wire:navigate class="block text-sm">{{ __('Forgot it? Use your recovery code in Settings → Vault') }}</flux:link>
    </form>
@endif
