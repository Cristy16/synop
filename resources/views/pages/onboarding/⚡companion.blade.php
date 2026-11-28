<?php

use App\Actions\Settings\SkipOnboarding;
use App\Actions\Settings\UpdateCompanion;
use App\Enums\Companion;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Meet your companion')] class extends Component {
    /** 1 = meet the companions, 2 = pick one, 3 = name it. */
    public int $step = 1;

    public string $companion = 'cat';

    public string $companion_name = '';

    public function mount(): void
    {
        // Already set up: nothing to do here.
        if (Auth::user()->onboarded_at !== null) {
            $this->redirectRoute('today', navigate: true);

            return;
        }

        $this->companion = Auth::user()->companion->value;
    }

    public function pick(string $companion): void
    {
        $this->companion = (Companion::tryFrom($companion) ?? Companion::Cat)->value;
    }

    public function next(): void
    {
        $this->step = min(3, $this->step + 1);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    /**
     * Save through the UpdateCompanion Action. A full page load (not wire:navigate)
     * so the whole app picks up the new colours.
     */
    public function finish(UpdateCompanion $updateCompanion): void
    {
        $updateCompanion->handle(Auth::user(), [
            'companion' => $this->companion,
            'companion_name' => $this->companion_name,
        ]);

        $this->redirectRoute('today');
    }

    public function skip(SkipOnboarding $skipOnboarding): void
    {
        $skipOnboarding->handle(Auth::user());

        $this->redirectRoute('today');
    }

    #[Computed]
    public function selected(): Companion
    {
        return Companion::tryFrom($this->companion) ?? Companion::Cat;
    }
}; ?>

<div class="flex flex-col gap-6">
    <div class="flex items-center justify-between gap-3">
        <flux:text class="text-sm font-bold">{{ __('Step :step of 3', ['step' => $step]) }}</flux:text>
        <button type="button" wire:click="skip" class="text-sm font-semibold underline underline-offset-4 text-muted hover:text-ink" data-test="skip-onboarding">
            {{ __('Skip, I\'ll take the cat') }}
        </button>
    </div>

    @if ($step === 1)
        <x-auth-header :title="__('Meet the companions')" :description="__('Pick a little friend to keep you company. Each one brings its own colours to the whole app.')" />

        <ul class="grid gap-3">
            @foreach (Companion::cases() as $option)
                <li
                    wire:key="meet-{{ $option->value }}"
                    data-companion="{{ $option->value }}"
                    style="{{ $option->cssVariables() }}"
                    class="flex items-center gap-3 rounded-3xl border-2 border-ink bg-paper p-3 text-ink"
                >
                    <x-companion :type="$option" size="sm" />
                    <div class="min-w-0">
                        <p class="font-extrabold">{{ $option->label() }}</p>
                        <p class="text-sm opacity-75">{{ $option->blurb() }}</p>
                    </div>
                </li>
            @endforeach
        </ul>

        <flux:button variant="primary" wire:click="next" class="w-full">{{ __('Choose one') }}</flux:button>
    @elseif ($step === 2)
        <x-auth-header :title="__('Pick your companion')" :description="__('You can change this later in Settings.')" />

        <x-companion.picker :selected="$this->selected" />
        <flux:error name="companion" />

        <x-companion.preview :companion="$this->selected" :name="$companion_name" />

        <div class="flex gap-3">
            <flux:button wire:click="back" class="flex-1">{{ __('Back') }}</flux:button>
            <flux:button variant="primary" wire:click="next" class="flex-1">{{ __('Next') }}</flux:button>
        </div>
    @else
        <x-auth-header :title="__('Name your companion')" :description="__('Or keep the suggested name.')" />

        <form wire:submit="finish" class="flex flex-col gap-6">
            <flux:input
                wire:model.live.debounce.300ms="companion_name"
                :label="__('Name')"
                :placeholder="$this->selected->defaultName()"
                maxlength="{{ UpdateCompanion::MAX_NAME_LENGTH }}"
                autocomplete="off"
                data-test="companion-name-input"
            />
            <flux:error name="companion" />

            <x-companion.preview :companion="$this->selected" :name="$companion_name" />

            <div class="flex gap-3">
                <flux:button type="button" wire:click="back" class="flex-1">{{ __('Back') }}</flux:button>
                <flux:button variant="primary" type="submit" class="flex-1" data-test="finish-onboarding">{{ __('Let\'s go') }}</flux:button>
            </div>
        </form>
    @endif
</div>
