<?php

use App\Actions\PersonalCare\CreateConflictRule;
use App\Actions\PersonalCare\CreateIngredientTag;
use App\Actions\PersonalCare\DeleteConflictRule;
use App\Actions\PersonalCare\DeleteIngredientTag;
use App\Actions\PersonalCare\UpdateIngredientTag;
use App\Enums\ConflictScope;
use App\Models\ConflictRule;
use App\Models\IngredientTag;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Conflict rules')] class extends Component {
    // Ingredient group window. The id is locked against tampering.
    #[Locked]
    public ?int $editingTagId = null;

    /** The rule in the delete confirm. Locked: set only by askDeleteRule(). */
    #[Locked]
    public ?int $confirmRuleId = null;
    public string $name = '';
    public string $keywords = '';

    // Rule window.
    public string $tag_a_id = '';
    public string $tag_b_id = '';
    public string $scope = 'same_routine';
    public string $note = '';

    /**
     * @return Collection<int, IngredientTag>
     */
    #[Computed]
    public function tags(): Collection
    {
        return IngredientTag::withCount('products')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, ConflictRule>
     */
    #[Computed]
    public function rules(): Collection
    {
        return ConflictRule::with('tagA', 'tagB')->orderBy('id')->get();
    }

    public function createTag(): void
    {
        $this->resetTagForm();
        Flux::modal('tag-form')->show();
    }

    public function editTag(int $id): void
    {
        $tag = IngredientTag::findOrFail($id);

        $this->resetTagForm();
        $this->editingTagId = $tag->id;
        $this->name = $tag->name;
        $this->keywords = implode("\n", $tag->keywords);

        Flux::modal('tag-form')->show();
    }

    public function saveTag(CreateIngredientTag $create, UpdateIngredientTag $update): void
    {
        // Clear errors from an earlier try: the Actions validate, not this page.
        $this->resetValidation();
        $input = ['name' => $this->name, 'keywords' => $this->keywords];

        $this->editingTagId === null
            ? $create->handle(Auth::user(), $input)
            : $update->handle(Auth::user(), IngredientTag::findOrFail($this->editingTagId), $input);

        Flux::modal('tag-form')->close();
        Flux::toast(variant: 'success', text: __('Group saved. Your products were matched again.'));
        $this->resetTagForm();
    }

    public function deleteTag(DeleteIngredientTag $delete): void
    {
        $delete->handle(Auth::user(), IngredientTag::findOrFail($this->editingTagId));

        Flux::modal('confirm-delete-tag')->close();
        Flux::modal('tag-form')->close();
        Flux::toast(text: __('Group deleted.'));
        $this->resetTagForm();
    }

    public function createRule(): void
    {
        $this->resetValidation();
        $this->reset('tag_a_id', 'tag_b_id', 'scope', 'note');
        Flux::modal('rule-form')->show();
    }

    public function saveRule(CreateConflictRule $create): void
    {
        $this->resetValidation();

        $create->handle(Auth::user(), [
            'tag_a_id' => $this->tag_a_id,
            'tag_b_id' => $this->tag_b_id,
            'scope' => $this->scope,
            'note' => $this->note,
        ]);

        Flux::modal('rule-form')->close();
        Flux::toast(variant: 'success', text: __('Rule added.'));
        $this->reset('tag_a_id', 'tag_b_id', 'scope', 'note');
    }

    /**
     * Open the styled delete confirm. Another user's rule is a 404 (rule 11).
     */
    public function askDeleteRule(int $id): void
    {
        $this->confirmRuleId = ConflictRule::findOrFail($id)->id;

        Flux::modal('confirm-delete-rule')->show();
    }

    public function deleteRule(int $id, DeleteConflictRule $delete): void
    {
        $delete->handle(Auth::user(), ConflictRule::findOrFail($id));

        Flux::modal('confirm-delete-rule')->close();
        $this->confirmRuleId = null;

        Flux::toast(text: __('Rule deleted.'));
    }

    private function resetTagForm(): void
    {
        $this->resetValidation();
        $this->reset('editingTagId', 'name', 'keywords');
    }
}; ?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <x-care.tabs current="care.conflicts" />

    {{-- Rules --}}
    <section class="ink-card overflow-hidden">
        <header class="flex items-center gap-2 border-b border-line px-4 py-3">
            <flux:heading level="2" size="lg" class="flex-1">{{ __('My rules') }}</flux:heading>
            <flux:button size="sm" variant="primary" icon="plus" wire:click="createRule" data-test="add-rule-button">{{ __('Add rule') }}</flux:button>
        </header>
        <ul class="divide-y divide-line">
            @forelse ($this->rules as $rule)
                <li wire:key="rule-{{ $rule->id }}" class="flex items-start gap-3 px-4 py-3">
                    <div class="min-w-0 flex-1 text-sm">
                        <span class="font-bold">{{ $rule->tagA->name }} ✕ {{ $rule->tagB->name }}</span>
                        <span class="text-muted">· {{ __($rule->scope->label()) }}</span>
                        @if ($rule->note)<span class="block text-xs italic text-muted">“{{ $rule->note }}”</span>@endif
                    </div>
                    <flux:button size="xs" variant="ghost" icon="trash" wire:click="askDeleteRule({{ $rule->id }})" :aria-label="__('Delete rule')" />
                </li>
            @empty
                <li class="px-4 py-6 text-sm text-muted">
                    {{ __('No rules yet. Write your own, e.g. "AHA ✕ Retinoid · in the same routine". Synop only warns you; it doesn\'t give skincare advice.') }}
                </li>
            @endforelse
        </ul>
    </section>

    {{-- Ingredient groups --}}
    <section class="ink-card overflow-hidden">
        <header class="flex items-center gap-2 border-b border-line px-4 py-3">
            <flux:heading level="2" size="lg" class="flex-1">{{ __('Ingredient groups') }}</flux:heading>
            <flux:button size="sm" variant="ghost" icon="plus" wire:click="createTag" data-test="add-tag-button">{{ __('Add group') }}</flux:button>
        </header>
        <ul class="divide-y divide-line">
            @forelse ($this->tags as $tag)
                <li wire:key="tag-{{ $tag->id }}">
                    <button type="button" wire:click="editTag({{ $tag->id }})" class="block w-full px-4 py-3 text-start">
                        <span class="flex items-center justify-between gap-3 text-sm font-bold">
                            {{ $tag->name }}
                            <span class="text-xs font-normal text-muted">{{ trans_choice(':count product|:count products', $tag->products_count) }}</span>
                        </span>
                        <span class="mt-1 block break-words text-xs text-muted">{{ implode(', ', $tag->keywords) }}</span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-muted">{{ __('No groups yet.') }}</li>
            @endforelse
        </ul>
    </section>

    {{-- Group window --}}
    <flux:modal name="tag-form" class="w-full max-w-md">
        <form wire:submit="saveTag" class="space-y-5">
            <flux:heading size="lg">{{ $editingTagId === null ? __('Add group') : __('Edit group') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" :placeholder="__('e.g. AHA')" required />
            <flux:textarea wire:model="keywords" :label="__('Ingredient names')" :description="__('One per line or separated by commas. A product joins the group when its ingredient list contains any of them.')" rows="5" />
            <div class="flex flex-wrap items-center justify-between gap-3">
                @if ($editingTagId !== null)
                    <flux:button variant="danger" x-on:click="$flux.modal('confirm-delete-tag').show()" data-test="delete-tag-button">{{ __('Delete') }}</flux:button>
                @endif
                <div class="ms-auto flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-tag-button">{{ __('Save') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Rule window --}}
    <flux:modal name="rule-form" class="w-full max-w-md">
        <form wire:submit="saveRule" class="space-y-5">
            <flux:heading size="lg">{{ __('Add rule') }}</flux:heading>
            <div class="grid grid-cols-2 gap-3">
                <flux:select wire:model="tag_a_id" :label="__('Group')" :placeholder="__('Choose…')">
                    @foreach ($this->tags as $tag)
                        <flux:select.option :value="$tag->id">{{ $tag->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="tag_b_id" :label="__('Not with')" :placeholder="__('Choose…')">
                    @foreach ($this->tags as $tag)
                        <flux:select.option :value="$tag->id">{{ $tag->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:radio.group wire:model="scope" :label="__('When')">
                @foreach (ConflictScope::cases() as $option)
                    <flux:radio :value="$option->value" :label="__($option->label())" />
                @endforeach
            </flux:radio.group>
            <flux:input wire:model="note" :label="__('Your note')" :placeholder="__('Optional, shown in the warning')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="save-rule-button">{{ __('Add rule') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Styled delete confirms, not the browser's popup (D-072) --}}
    <flux:modal name="confirm-delete-rule" class="w-full max-w-sm">
        <div class="space-y-5">
            <flux:heading size="lg">{{ __('Delete this rule?') }}</flux:heading>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                @if ($confirmRuleId)
                    <flux:button variant="danger" wire:click="deleteRule({{ $confirmRuleId }})" data-test="confirm-delete-rule">{{ __('Delete') }}</flux:button>
                @endif
            </div>
        </div>
    </flux:modal>

    <flux:modal name="confirm-delete-tag" class="w-full max-w-sm">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Delete this group?') }}</flux:heading>
                <flux:text>{{ __('Rules that use it are deleted too.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="deleteTag" data-test="confirm-delete-tag">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
