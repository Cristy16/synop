<?php

use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\DeleteProduct;
use App\Actions\PersonalCare\ProductBookkeeping;
use App\Actions\PersonalCare\UpdateProduct;
use App\Enums\CategoryKind;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Models\Account;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Services\CareSummary;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Livewire\Concerns\ScansIngredientLabels;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Personal Care')] class extends Component {
    use ScansIngredientLabels;

    // Filters, kept in the address bar.
    #[Url]
    public string $type = '';
    /** Whether the folded "Used up" card is open (D-072). */
    #[Url(as: 'used')]
    public bool $showUsed = false;

    /**
     * Which folded parts of the product form are open (D-072). Kept here, not in the
     * browser, so a part with an error stays open after a failed save.
     *
     * @var array{dates: bool, details: bool, money: bool}
     */
    public array $sections = ['dates' => false, 'details' => false, 'money' => false];

    /** The fields in each folded part, to open the one holding an error. */
    private const SECTION_FIELDS = [
        'dates' => ['purchased_on', 'opened_on', 'pao_months', 'printed_expiry_on'],
        'details' => ['category', 'ingredients_text', 'notes'],
        'money' => ['record_expense', 'account_id', 'category_id'],
    ];

    /** The product in the edit window; null when adding. Locked against tampering. */
    #[Locked]
    public ?int $editingId = null;

    public string $form_type = 'skincare';
    public string $brand = '';
    public string $name = '';
    public string $category = '';
    public string $price = '';
    public string $purchased_on = '';
    public string $opened_on = '';
    public string $pao_months = '';
    public string $printed_expiry_on = '';
    public string $quantity = '1';
    public string $status = 'unopened';
    public string $ingredients_text = '';
    public string $units_left = '';
    public string $low_stock_threshold = '';
    public string $notes = '';
    public bool $record_expense = false;
    public string $account_id = '';
    public string $category_id = '';

    /** The product being deleted. */
    #[Locked]
    public ?int $deletingId = null;

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return $this->listed([ProductStatus::Unopened, ProductStatus::InUse]);
    }

    /**
     * Finished and discarded products, for the folded "Used up" card (D-072).
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function usedUp(): Collection
    {
        return $this->listed([ProductStatus::Finished, ProductStatus::Discarded]);
    }

    public function toggleSection(string $section): void
    {
        if (array_key_exists($section, $this->sections)) {
            $this->sections[$section] = ! $this->sections[$section];
        }
    }

    public function setStatus(string $status): void
    {
        if (ProductStatus::tryFrom($status) !== null) {
            $this->status = $status;
        }
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function expiringSoon(): Collection
    {
        return app(CareSummary::class)->expiringSoon(Auth::user());
    }

    /**
     * @return Collection<int, Account>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return Account::orderBy('name')->get();
    }

    /**
     * @return Collection<int, TransactionCategory>
     */
    #[Computed]
    public function expenseCategories(): Collection
    {
        return TransactionCategory::where('kind', CategoryKind::Expense->value)->orderBy('name')->get();
    }

    #[Computed]
    public function deleting(): ?Product
    {
        return $this->deletingId === null ? null : Product::find($this->deletingId);
    }

    #[Computed]
    public function deletingExpense(): ?Transaction
    {
        return $this->deleting === null ? null : app(ProductBookkeeping::class)->expenseOf($this->deleting);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->form_type = ProductType::tryFrom($this->type)?->value ?? 'skincare';
        $this->purchased_on = now(Auth::user()->timezone)->toDateString();

        Flux::modal('product-form')->show();
    }

    public function edit(int $id): void
    {
        $product = Product::findOrFail($id);
        $expense = app(ProductBookkeeping::class)->expenseOf($product);

        $this->resetForm();
        $this->editingId = $product->id;
        $this->form_type = $product->type->value;
        $this->brand = $product->brand ?? '';
        $this->name = $product->name;
        $this->category = $product->category ?? '';
        $this->price = $product->price_cents?->toDecimalString() ?? '';
        $this->purchased_on = $product->purchased_on?->toDateString() ?? '';
        $this->opened_on = $product->opened_on?->toDateString() ?? '';
        $this->pao_months = (string) ($product->pao_months ?? '');
        $this->printed_expiry_on = $product->printed_expiry_on?->toDateString() ?? '';
        $this->quantity = (string) $product->quantity;
        $this->status = $product->status->value;
        $this->ingredients_text = $product->ingredients_text ?? '';
        $this->units_left = (string) ($product->units_left ?? '');
        $this->low_stock_threshold = (string) ($product->low_stock_threshold ?? '');
        $this->notes = $product->notes ?? '';
        $this->record_expense = $expense !== null;
        $this->account_id = (string) ($expense->account_id ?? $this->defaultAccountId());
        $this->category_id = (string) ($expense->category_id ?? $this->defaultCategoryId());
        $this->sections = [
            'dates' => $this->opened_on !== '' || $this->pao_months !== '' || $this->printed_expiry_on !== '',
            'details' => $this->category !== '' || $this->ingredients_text !== '' || $this->notes !== '',
            'money' => $this->record_expense,
        ];

        Flux::modal('product-form')->show();
    }

    public function save(CreateProduct $createProduct, UpdateProduct $updateProduct): void
    {
        // Clear errors from an earlier try: the Actions validate, not this page.
        $this->resetValidation();

        $vitamin = $this->form_type === ProductType::Vitamin->value;
        $input = [
            'type' => $this->form_type,
            'brand' => $this->brand,
            'name' => $this->name,
            'category' => $this->category,
            'price' => $this->price,
            'purchased_on' => $this->purchased_on === '' ? null : $this->purchased_on,
            'opened_on' => $this->opened_on === '' ? null : $this->opened_on,
            'pao_months' => $this->pao_months === '' ? null : $this->pao_months,
            'printed_expiry_on' => $this->printed_expiry_on === '' ? null : $this->printed_expiry_on,
            'quantity' => $this->quantity === '' ? null : $this->quantity,
            'status' => $this->status,
            'ingredients_text' => $this->ingredients_text,
            'units_left' => $vitamin && $this->units_left !== '' ? $this->units_left : null,
            'low_stock_threshold' => $vitamin && $this->low_stock_threshold !== '' ? $this->low_stock_threshold : null,
            'notes' => $this->notes,
            'record_expense' => $this->record_expense,
            'account_id' => $this->record_expense ? $this->account_id : null,
            'category_id' => $this->record_expense ? $this->category_id : null,
        ];

        try {
            $this->editingId === null
                ? $createProduct->handle(Auth::user(), $input)
                : $updateProduct->handle(Auth::user(), Product::findOrFail($this->editingId), $input);
        } catch (ValidationException $e) {
            // Open any folded part that holds an error, so it can be seen.
            foreach (self::SECTION_FIELDS as $section => $fields) {
                if (array_intersect($fields, array_keys($e->errors())) !== []) {
                    $this->sections[$section] = true;
                }
            }

            throw $e;
        }

        Flux::modal('product-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId === null ? __('Product added.') : __('Product saved.'));
        $this->resetForm();
    }

    public function askDelete(int $id): void
    {
        $this->deletingId = Product::findOrFail($id)->id;

        Flux::modal('product-form')->close();
        Flux::modal('delete-product')->show();
    }

    /**
     * @param  bool  $putMoneyBack  the answer to "was this a mistake?" (only asked when there's an expense)
     */
    public function delete(DeleteProduct $deleteProduct, bool $putMoneyBack = false): void
    {
        $deleteProduct->handle(Auth::user(), Product::findOrFail($this->deletingId), $putMoneyBack);

        Flux::modal('delete-product')->close();
        Flux::toast(text: $putMoneyBack ? __('Product deleted. The money is back in the account.') : __('Product deleted.'));
        $this->reset('deletingId');
        $this->resetForm();
    }

    private function defaultAccountId(): string
    {
        return (string) ($this->accounts->first()?->id ?? '');
    }

    private function defaultCategoryId(): string
    {
        $categories = $this->expenseCategories;

        return (string) (($categories->firstWhere('name', 'Personal Care') ?? $categories->first())?->id ?? '');
    }

    /**
     * Products with these statuses, following the type chips.
     *
     * @param  list<ProductStatus>  $statuses
     * @return Collection<int, Product>
     */
    private function listed(array $statuses): Collection
    {
        $type = ProductType::tryFrom($this->type);

        return Product::query()
            ->when($type !== null, fn (Builder $q) => $q->where('type', $type?->value))
            ->whereIn('status', array_map(fn (ProductStatus $status) => $status->value, $statuses))
            ->orderBy('type')
            ->orderBy('name')
            ->get();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset('sections');
        $this->reset('editingId', 'form_type', 'brand', 'name', 'category', 'price', 'purchased_on', 'opened_on', 'pao_months',
            'printed_expiry_on', 'quantity', 'status', 'ingredients_text', 'units_left', 'low_stock_threshold', 'notes', 'record_expense', 'labelPhoto');
        $this->account_id = $this->defaultAccountId();
        $this->category_id = $this->defaultCategoryId();
    }
}; ?>

@php
    $today = now(auth()->user()->timezone)->toDateString();
    $currentType = ProductType::tryFrom($type);
    $expiryLabel = function (Product $product) use ($today): ?array {
        if ($product->expires_on === null) {
            return null;
        }

        $date = $product->expires_on->toDateString();
        $days = (int) \Carbon\CarbonImmutable::parse($today)->diffInDays(\Carbon\CarbonImmutable::parse($date), false);

        return match (true) {
            $days < 0 => [__('Expired :date', ['date' => $product->expires_on->format('M j')]), true],
            $days === 0 => [__('Expires today'), true],
            $days <= \App\Services\CareSummary::EXPIRING_SOON_DAYS => [trans_choice('Expires in :count day|Expires in :count days', $days), true],
            default => [__('Expires :date', ['date' => $product->expires_on->format('M j, Y')]), false],
        };
    };
@endphp

<div class="mx-auto w-full max-w-3xl space-y-6 pb-24">
    <x-care.tabs current="care.products" />

    @php
        $chip = 'inline-flex min-h-9 items-center gap-1 rounded-full border-2 px-3 text-sm font-bold transition';
        $chipOn = 'border-companion bg-companion text-ink';
        $chipOff = 'border-line text-muted hover:text-zinc-800 dark:hover:text-white';
    @endphp

    {{-- Expiring soon --}}
    @if ($this->expiringSoon->isNotEmpty())
        <section class="ink-card border-amber-400! bg-amber-50! p-4 dark:border-amber-700/70! dark:bg-amber-950/30!" data-test="expiring-soon">
            <flux:heading level="2" size="lg" class="flex items-center gap-2">
                <flux:icon name="exclamation-triangle" variant="mini" class="text-amber-600 dark:text-amber-400" />
                {{ __('Expiring soon') }}
            </flux:heading>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($this->expiringSoon as $product)
                    @php [$label] = $expiryLabel($product); $gone = $product->expires_on->toDateString() < $today; @endphp
                    <button type="button" wire:key="soon-{{ $product->id }}" wire:click="edit({{ $product->id }})"
                        class="inline-flex items-center gap-2 rounded-full border-2 border-amber-400/70 bg-white/70 px-3 py-1 text-start text-sm dark:bg-white/5">
                        <span class="font-bold">{{ $product->displayName() }}</span>
                        <span @class(['text-xs', 'font-bold text-red-600 dark:text-red-400' => $gone, 'text-amber-700 dark:text-amber-400' => ! $gone])>{{ $label }}</span>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Type chips, and Add on desktop --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Show') }}">
            <button type="button" wire:click="$set('type', '')" aria-pressed="{{ $currentType === null ? 'true' : 'false' }}"
                @class([$chip, $chipOn => $currentType === null, $chipOff => $currentType !== null]) data-test="filter-all">{{ __('All') }}</button>
            @foreach (ProductType::cases() as $option)
                <button type="button" wire:click="$set('type', '{{ $option->value }}')" aria-pressed="{{ $currentType === $option ? 'true' : 'false' }}"
                    @class([$chip, $chipOn => $currentType === $option, $chipOff => $currentType !== $option]) data-test="filter-{{ $option->value }}">
                    <flux:icon :name="$option->icon()" variant="micro" />
                    {{ __($option->label()) }}
                </button>
            @endforeach
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create" class="max-sm:hidden" data-test="add-product-button">{{ __('Add product') }}</flux:button>
    </div>

    {{-- Products in use or unopened, as cards (D-072) --}}
    @if ($this->products->isEmpty())
        <div class="ink-card" data-test="empty-state">
            <x-empty-state :message="__('No products yet. Tap + to add your skincare, makeup and vitamins.')" />
        </div>
    @else
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($this->products as $product)
                @php $expiry = $expiryLabel($product); @endphp
                <li wire:key="product-{{ $product->id }}">
                    <button type="button" wire:click="edit({{ $product->id }})" class="ink-card flex h-full w-full items-start gap-3 p-4 text-start transition hover:-translate-y-0.5" data-test="product-card">
                        <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-accent-soft text-ink dark:text-paper">
                            <flux:icon :name="$product->type->icon()" class="size-5" data-test="product-icon-{{ $product->type->value }}" />
                        </span>
                        <span class="min-w-0 flex-1 space-y-1.5">
                            <span class="block break-words font-bold leading-tight">{{ $product->displayName() }}</span>
                            <span class="block text-xs text-muted">
                                {{ $product->category ?: __($product->type->label()) }}@if ($product->quantity > 1) · × {{ $product->quantity }}@endif
                            </span>
                            <span class="flex flex-wrap gap-1.5 text-xs font-bold">
                                <span @class([
                                    'rounded-full px-2 py-0.5',
                                    'bg-green-500/15 text-green-700 dark:text-green-400' => $product->status === ProductStatus::InUse,
                                    'bg-sky-500/15 text-sky-700 dark:text-sky-400' => $product->status === ProductStatus::Unopened,
                                ])>{{ __($product->status->label()) }}</span>
                                @if ($expiry)
                                    @php $gone = $product->expires_on->toDateString() < $today; @endphp
                                    <span @class([
                                        'rounded-full px-2 py-0.5',
                                        'bg-red-500/15 text-red-600 dark:text-red-400' => $gone,
                                        'bg-amber-500/15 text-amber-700 dark:text-amber-400' => $expiry[1] && ! $gone,
                                        'bg-accent-soft text-muted' => ! $expiry[1],
                                    ]) data-test="expiry-chip">{{ $expiry[0] }}</span>
                                @endif
                                @if ($product->type === ProductType::Vitamin && $product->units_left !== null)
                                    <span @class([
                                        'rounded-full px-2 py-0.5',
                                        'bg-amber-500/15 text-amber-700 dark:text-amber-400' => $product->low_stock_threshold !== null && $product->units_left <= $product->low_stock_threshold,
                                        'bg-accent-soft text-muted' => $product->low_stock_threshold === null || $product->units_left > $product->low_stock_threshold,
                                    ])>{{ trans_choice(':count tablet left|:count tablets left', $product->units_left) }}</span>
                                @endif
                            </span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Used up: finished and discarded, folded (D-072) --}}
    @if ($this->usedUp->isNotEmpty())
        <section class="ink-card overflow-hidden" data-test="used-up">
            <button type="button" wire:click="$toggle('showUsed')" aria-expanded="{{ $showUsed ? 'true' : 'false' }}"
                class="flex w-full items-center gap-2 px-4 py-3 text-start" data-test="toggle-used">
                <flux:icon :name="$showUsed ? 'chevron-down' : 'chevron-right'" variant="micro" />
                <flux:heading level="2" size="lg" class="flex-1">{{ __('Used up') }}</flux:heading>
                <span class="text-sm font-bold tabular-nums text-muted">{{ $this->usedUp->count() }}</span>
            </button>
            @if ($showUsed)
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($this->usedUp as $product)
                        <li wire:key="used-{{ $product->id }}">
                            <button type="button" wire:click="edit({{ $product->id }})" class="flex w-full items-center gap-3 px-4 py-3 text-start">
                                <flux:icon :name="$product->type->icon()" variant="mini" class="text-muted" />
                                <span class="min-w-0 flex-1 break-words text-sm text-muted">{{ $product->displayName() }}</span>
                                <span class="ink-chip">{{ __($product->status->label()) }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- The round + button, above the phone's bottom nav --}}
    <button
        type="button"
        wire:click="create"
        class="fixed end-4 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-30 grid size-14 place-items-center rounded-full border-2 border-ink bg-companion text-ink shadow-lg transition hover:scale-105 lg:end-8 lg:bottom-8"
        aria-label="{{ __('Add product') }}"
        data-test="add-product-fab"
    >
        <flux:icon name="plus" class="size-7" />
    </button>

    {{-- Add / edit window: the essentials first, the rest folded (D-072) --}}
    <flux:modal name="product-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId === null ? __('Add product') : __('Edit product') }}</flux:heading>

            <flux:radio.group wire:model.live="form_type" variant="segmented" :label="__('Type')">
                @foreach (ProductType::cases() as $option)
                    <flux:radio :value="$option->value" :label="__($option->label())" />
                @endforeach
            </flux:radio.group>

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="brand" :label="__('Brand')" :placeholder="__('Optional')" />
                <flux:input wire:model="name" :label="__('Name')" required />
            </div>

            <div class="space-y-2">
                <flux:label>{{ __('Status') }}</flux:label>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Status') }}">
                    @foreach (ProductStatus::cases() as $option)
                        @php $on = $status === $option->value; @endphp
                        <button type="button" wire:click="setStatus('{{ $option->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class([$chip, $chipOn => $on, $chipOff => ! $on]) data-test="set-status-{{ $option->value }}">{{ __($option->label()) }}</button>
                    @endforeach
                </div>
                <flux:error name="status" />
            </div>

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="price" :label="__('Price paid')" inputmode="decimal" placeholder="0.00" />
                <flux:input wire:model="quantity" type="number" min="0" :label="__('Quantity')" />
            </div>

            @if ($form_type === 'vitamin')
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="units_left" type="number" min="0" :label="__('Tablets left')" />
                    <flux:input wire:model="low_stock_threshold" type="number" min="0" :label="__('Warn when left')" data-test="low-stock-threshold" />
                </div>
                <flux:text class="-mt-2 text-xs">{{ __('You get a "running low" alert when this many tablets are left. Set dose times on the Vitamins page.') }}</flux:text>
            @endif

            @php
                $folds = [
                    'dates' => [__('Dates & expiry'), 'calendar'],
                    'details' => [__('Kind, ingredients & notes'), 'document-text'],
                    'money' => [__('Record in Finance'), 'banknotes'],
                ];
            @endphp
            <div class="divide-y divide-line rounded-2xl border-2 border-line">
                @foreach ($folds as $key => [$title, $icon])
                    <div data-test="section-{{ $key }}" data-open="{{ $sections[$key] ? 'true' : 'false' }}">
                        <button type="button" wire:click="toggleSection('{{ $key }}')" aria-expanded="{{ $sections[$key] ? 'true' : 'false' }}"
                            class="flex w-full items-center gap-2 px-4 py-3 text-start text-sm font-bold">
                            <flux:icon :name="$icon" variant="mini" class="text-muted" />
                            <span class="flex-1">{{ $title }}</span>
                            @if ($key === 'money' && $record_expense)<span class="ink-chip">{{ __('On') }}</span>@endif
                            <flux:icon :name="$sections[$key] ? 'chevron-up' : 'chevron-down'" variant="micro" class="text-muted" />
                        </button>

                        @if ($sections[$key])
                            <div class="space-y-4 px-4 pb-4">
                                @if ($key === 'dates')
                                    <div class="grid grid-cols-2 gap-3">
                                        <flux:input wire:model="purchased_on" type="date" :label="__('Bought')" />
                                        <flux:input wire:model="opened_on" type="date" :label="__('Opened')" />
                                    </div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <flux:input wire:model="pao_months" type="number" min="1" max="120" :label="__('Use within (months)')" :description="__('After opening (PAO)')" />
                                        <flux:input wire:model="printed_expiry_on" type="date" :label="__('Printed expiry')" />
                                    </div>
                                @elseif ($key === 'details')
                                    <flux:input wire:model="category" :label="__('Kind')" :placeholder="__('e.g. serum, lip tint')" />
                                    <div class="space-y-2">
                                        <flux:textarea wire:model="ingredients_text" :label="__('Ingredients')" :placeholder="__('Paste the ingredient list')" rows="3" />
                                        <x-ingredient-label-scan />
                                    </div>
                                    <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />
                                @else
                                    {{-- Record as expense (D-045) --}}
                                    <flux:switch wire:model.live="record_expense" :label="__('Record as an expense in Finance')" align="left" data-test="record-expense" />
                                    @if ($record_expense)
                                        @if ($this->accounts->isEmpty())
                                            <flux:text class="text-sm">{{ __('Add an account in Finance first.') }}</flux:text>
                                        @else
                                            <div class="grid grid-cols-2 gap-3">
                                                <flux:select wire:model="account_id" :label="__('Paid from')">
                                                    @foreach ($this->accounts as $option)
                                                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                                <flux:select wire:model="category_id" :label="__('Category')">
                                                    @foreach ($this->expenseCategories as $option)
                                                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                            </div>
                                        @endif
                                    @endif
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                @if ($editingId !== null)
                    <flux:button variant="danger" wire:click="askDelete({{ $editingId }})" data-test="delete-product-button">{{ __('Delete') }}</flux:button>
                @endif
                <div class="ms-auto flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-product-button">{{ __('Save') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Delete window: asks about the money only when there's an expense (D-045) --}}
    <flux:modal name="delete-product" class="w-full max-w-md">
        @if ($this->deleting)
            <div class="space-y-5">
                <flux:heading size="lg">{{ __('Delete :name?', ['name' => $this->deleting->displayName()]) }}</flux:heading>

                @if ($this->deletingExpense)
                    @php $expense = $this->deletingExpense; @endphp
                    <flux:text data-test="money-question">
                        {{ __('It was recorded as a :amount expense from :account. Was this entry a mistake? Should the :amount go back to :account?', [
                            'amount' => money($expense->amount_cents),
                            'account' => $expense->account->name,
                        ]) }}
                    </flux:text>
                    <div class="flex flex-col gap-2">
                        <flux:button variant="danger" wire:click="delete(true)" data-test="delete-refund">
                            {{ __('Yes, put :amount back', ['amount' => money($expense->amount_cents)]) }}
                        </flux:button>
                        <flux:button wire:click="delete(false)" data-test="delete-keep">{{ __('No, keep the expense') }}</flux:button>
                        <flux:modal.close><flux:button variant="ghost" class="w-full">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    </div>
                @else
                    <flux:text>{{ __('Used it up? You can mark it "Finished" instead to keep it in your history.') }}</flux:text>
                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                        <flux:button variant="danger" wire:click="delete(false)" data-test="delete-confirm">{{ __('Delete') }}</flux:button>
                    </div>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
