<?php

use App\Actions\Settings\UpdateCompanion;
use App\Enums\Companion;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Companion')] class extends Component {
    public string $companion = 'cat';

    public string $companion_name = '';

    public function mount(): void
    {
        $user = Auth::user();

        $this->companion = $user->companion->value;
        $this->companion_name = $user->companion_name ?? '';
    }

    public function pick(string $companion): void
    {
        $this->companion = (Companion::tryFrom($companion) ?? Companion::Cat)->value;
    }

    /**
     * Save through the UpdateCompanion Action, then reload the page fully
     * (not wire:navigate) so the whole app recolours.
     */
    public function save(UpdateCompanion $updateCompanion): void
    {
        $updateCompanion->handle(Auth::user(), [
            'companion' => $this->companion,
            'companion_name' => $this->companion_name,
        ]);

        session()->flash('companion-saved', true);

        $this->redirectRoute('companion.edit');
    }

    #[Computed]
    public function selected(): Companion
    {
        return Companion::tryFrom($this->companion) ?? Companion::Cat;
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Companion') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Companion')" :subheading="__('Your companion and the colours it brings to the app')">
        <form wire:submit="save" class="my-6 w-full space-y-6">
            @if (session('companion-saved'))
                <flux:callout variant="success" icon="check-circle" :heading="__('Companion saved.')" data-test="companion-saved" />
            @endif

            <div class="space-y-2">
                <flux:label>{{ __('Character') }}</flux:label>
                <x-companion.picker :selected="$this->selected" />
                <flux:error name="companion" />
            </div>

            <flux:input
                wire:model.live.debounce.300ms="companion_name"
                :label="__('Name')"
                :description="__('Leave empty to use the suggested name.')"
                :placeholder="$this->selected->defaultName()"
                maxlength="{{ UpdateCompanion::MAX_NAME_LENGTH }}"
                autocomplete="off"
                data-test="companion-name-input"
            />

            <x-companion.preview :companion="$this->selected" :name="$companion_name" />

            <flux:button variant="primary" type="submit" data-test="update-companion-button">
                {{ __('Save') }}
            </flux:button>
        </form>
    </x-pages::settings.layout>
</section>
