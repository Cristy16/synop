<?php

use App\Actions\Finance\CreateContact;
use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\DeleteContact;
use App\Actions\Finance\DeleteDebt;
use App\Actions\Finance\DebtPlanInput;
use App\Actions\Finance\DeleteDebtPayment;
use App\Actions\Finance\UpdateContact;
use App\Actions\Finance\UpdateDebt;
use App\Enums\DebtDirection;
use App\Enums\DebtStatus;
use App\Enums\Frequency;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Services\DebtSummary;
use App\Services\InstallmentPlan;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Debts')] class extends Component {
    /** Whether the folded "Paid off" card is open (D-071). */
    #[Url(as: 'paid')]
    public bool $showPaid = false;

    /** True while the contact window was opened from the debt form's "New person…". */
    public bool $contactForDebt = false;

    /** The direction chips (D-069): '' = all, or a DebtDirection value. */
    #[Url(as: 'who')]
    public string $side = '';

    /** The payment in the delete confirm window. Locked: set only by askDeletePayment(). */
    #[Locked]
    public ?int $confirmPaymentId = null;

    /** The debt whose payments are listed under it. */
    public ?int $showPaymentsFor = null;

    // Contact window. Ids are locked: the browser can't swap in another record.
    #[Locked]
    public ?int $editingContactId = null;
    public string $contact_name = '';
    public string $contact_note = '';

    // Debt window.
    #[Locked]
    public ?int $editingDebtId = null;
    public string $contact_id = '';
    public string $direction = 'owed_to_me';
    public string $principal = '';
    public string $description = '';
    public string $account_id = '';
    public string $started_on = '';
    public string $due_on = '';

    // How it's paid back (D-044): one payment, or installments.
    public string $plan = 'one_off';
    public string $installment = '';
    public string $plan_frequency = 'monthly';
    public string $plan_interval = '2';
    /** @var list<string> */
    public array $plan_weekdays = [];
    public string $plan_day = '';
    public string $first_due_on = '';

    // Delete-contact window.
    #[Locked]
    public ?int $deletingContactId = null;
    public string $confirm_name = '';

    /**
     * @return list<array{contact: Contact, debts: Collection<int, Debt>, net: \App\Support\Money}>
     */
    #[Computed]
    public function groups(): array
    {
        // Open debts only; paid-off ones have their own card (D-071).
        $groups = app(DebtSummary::class)->byContact(Auth::user());
        $side = DebtDirection::tryFrom($this->side);

        if ($side === null) {
            return $groups;
        }

        // Only this direction's debts; contacts with none are hidden while filtering.
        $filtered = [];
        foreach ($groups as $group) {
            $group['debts'] = $group['debts']->filter(fn (Debt $debt) => $debt->direction === $side)->values();
            if ($group['debts']->isNotEmpty()) {
                $filtered[] = $group;
            }
        }

        return $filtered;
    }

    /**
     * The "Paid off" card's debts, following the direction chips (D-071).
     *
     * @return Collection<int, Debt>
     */
    #[Computed]
    public function paidOff(): Collection
    {
        return app(DebtSummary::class)->settled(Auth::user(), DebtDirection::tryFrom($this->side));
    }

    /**
     * "+ New person…" in the debt form: open the contact window on top.
     */
    public function updatedContactId(string $value): void
    {
        if ($value !== 'new') {
            return;
        }

        $this->contact_id = '';
        $this->resetContactForm();
        $this->contactForDebt = true;

        Flux::modal('contact-form')->show();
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
     * @return Collection<int, Contact>
     */
    #[Computed]
    public function contacts(): Collection
    {
        return Contact::orderBy('name')->get();
    }

    /**
     * @return Collection<int, DebtPayment>
     */
    #[Computed]
    public function payments(): Collection
    {
        return $this->showPaymentsFor === null
            ? new Collection
            : DebtPayment::with('account')->where('debt_id', $this->showPaymentsFor)->latest('paid_on')->latest('id')->get();
    }

    /**
     * "→ 6 payments, last on May 15", worked out live while the form is filled in.
     *
     * @return array{count: int, last: string}|null
     */
    #[Computed]
    public function planPreview(): ?array
    {
        if ($this->plan !== DebtPlanInput::INSTALLMENTS) {
            return null;
        }

        try {
            $plan = app(DebtPlanInput::class)->validate($this->planInput(), Money::parse($this->principal), $this->started_on ?: '0000-01-01');
        } catch (ValidationException|\InvalidArgumentException) {
            return null;
        }

        return $plan === null ? null : ['count' => $plan['count'], 'last' => $plan['last']];
    }

    #[Computed]
    public function deletingContact(): ?Contact
    {
        return $this->deletingContactId === null ? null : Contact::find($this->deletingContactId);
    }

    #[Computed]
    public function deletingHasOpenDebts(): bool
    {
        return $this->deletingContactId !== null
            && Debt::where('contact_id', $this->deletingContactId)->where('status', DebtStatus::Open->value)->exists();
    }

    #[On('debt-paid')]
    public function refreshAfterPayment(): void
    {
        // Re-render with the new remaining amounts.
    }

    // Contacts

    public function createContact(): void
    {
        $this->resetContactForm();
        Flux::modal('contact-form')->show();
    }

    public function editContact(int $id): void
    {
        $contact = Contact::findOrFail($id);

        $this->resetContactForm();
        $this->editingContactId = $contact->id;
        $this->contact_name = $contact->name;
        $this->contact_note = $contact->note ?? '';

        Flux::modal('contact-form')->show();
    }

    public function saveContact(CreateContact $createContact, UpdateContact $updateContact): void
    {
        // Clear errors from an earlier try: the Actions validate, not this page.
        $this->resetValidation();

        $input = ['name' => $this->contact_name, 'note' => $this->contact_note === '' ? null : $this->contact_note];

        $saved = null;

        $this->withFieldNames(['name' => 'contact_name', 'note' => 'contact_note'], function () use (&$saved, $createContact, $updateContact, $input) {
            $saved = $this->editingContactId === null
                ? $createContact->handle(Auth::user(), $input)
                : $updateContact->handle(Auth::user(), Contact::findOrFail($this->editingContactId), $input);
        });

        // Made from the debt form: pick the new person there.
        if ($this->contactForDebt && $saved instanceof Contact) {
            $this->contact_id = (string) $saved->id;
            unset($this->contacts);
        }

        Flux::modal('contact-form')->close();
        Flux::toast(variant: 'success', text: __('Contact saved.'));
        $this->resetContactForm();
    }

    public function askDeleteContact(int $id): void
    {
        $contact = Contact::findOrFail($id);

        $this->resetValidation();
        $this->deletingContactId = $contact->id;
        $this->confirm_name = '';

        Flux::modal('contact-form')->close();
        Flux::modal('delete-contact')->show();
    }

    public function deleteContact(DeleteContact $deleteContact): void
    {
        // Clear errors from an earlier try: the Actions validate, not this page.
        $this->resetValidation();

        $deleteContact->handle(Auth::user(), Contact::findOrFail($this->deletingContactId), $this->confirm_name);

        Flux::modal('delete-contact')->close();
        Flux::toast(text: __('Contact deleted.'));
        $this->reset('deletingContactId', 'confirm_name');
    }

    // Debts

    public function createDebt(?int $contactId = null): void
    {
        $this->resetDebtForm();
        $this->contact_id = (string) ($contactId !== null ? Contact::findOrFail($contactId)->id : '');
        $this->started_on = now(Auth::user()->timezone)->toDateString();

        Flux::modal('debt-form')->show();
    }

    public function editDebt(int $id): void
    {
        $debt = Debt::findOrFail($id);

        $this->resetDebtForm();
        $this->editingDebtId = $debt->id;
        $this->contact_id = (string) $debt->contact_id;
        $this->direction = $debt->direction->value;
        $this->principal = $debt->principal_cents->toDecimalString();
        $this->description = $debt->description ?? '';
        $this->account_id = (string) ($debt->account_id ?? '');
        $this->started_on = $debt->started_on->toDateString();
        $this->due_on = $debt->due_on?->toDateString() ?? '';

        if ($debt->installment_cents !== null) {
            $rules = app(InstallmentPlan::class)->rulesOf($debt);
            $current = $rules->last();

            $this->plan = DebtPlanInput::INSTALLMENTS;
            $this->installment = $debt->installment_cents->toDecimalString();
            $this->first_due_on = $rules->first()?->starts_on->toDateString() ?? '';

            if ($current !== null) {
                $this->plan_frequency = $current->frequency->value;
                $this->plan_interval = (string) ($current->interval ?? 2);
                $this->plan_weekdays = array_map('strval', $current->weekdays ?? []);
                $this->plan_day = (string) ($current->day_of_month ?? '');
            }
        }

        Flux::modal('debt-form')->show();
    }

    public function saveDebt(CreateDebt $createDebt, UpdateDebt $updateDebt): void
    {
        // Clear errors from an earlier try: the Actions validate, not this page.
        $this->resetValidation();

        $input = [
            'contact_id' => $this->contact_id,
            'direction' => $this->direction,
            'principal' => $this->principal,
            'description' => $this->description === '' ? null : $this->description,
            'account_id' => $this->account_id === '' ? null : $this->account_id,
            'started_on' => $this->started_on,
            'due_on' => $this->plan === DebtPlanInput::INSTALLMENTS || $this->due_on === '' ? null : $this->due_on,
            ...$this->planInput(),
        ];

        $names = ['frequency' => 'plan_frequency', 'interval' => 'plan_interval', 'weekdays' => 'plan_weekdays', 'day_of_month' => 'plan_day'];

        $this->withFieldNames($names, fn () => $this->editingDebtId === null
            ? $createDebt->handle(Auth::user(), $input)
            : $updateDebt->handle(Auth::user(), Debt::findOrFail($this->editingDebtId), $input));

        Flux::modal('debt-form')->close();
        Flux::toast(variant: 'success', text: __('Debt saved.'));
        $this->resetDebtForm();
    }

    public function deleteDebt(DeleteDebt $deleteDebt): void
    {
        Flux::modal('confirm-delete-debt')->close();
        $deleteDebt->handle(Auth::user(), Debt::findOrFail($this->editingDebtId));

        Flux::modal('debt-form')->close();
        Flux::toast(text: __('Debt deleted.'));
        $this->resetDebtForm();
    }

    // Payments

    public function togglePayments(int $debtId): void
    {
        $this->showPaymentsFor = $this->showPaymentsFor === $debtId ? null : Debt::withTrashed()->findOrFail($debtId)->id;
    }

    /**
     * Open the styled delete confirm for one payment. Another user's payment is a 404 (rule 11).
     */
    public function askDeletePayment(int $id): void
    {
        $this->confirmPaymentId = DebtPayment::findOrFail($id)->id;

        Flux::modal('confirm-delete-payment')->show();
    }

    public function deletePayment(int $id, DeleteDebtPayment $deleteDebtPayment): void
    {
        $deleteDebtPayment->handle(Auth::user(), DebtPayment::findOrFail($id));

        Flux::modal('confirm-delete-payment')->close();
        $this->confirmPaymentId = null;

        Flux::toast(text: __('Payment deleted.'));
    }

    // Helpers

    /**
     * Run an Action and rename its error keys to this page's field names.
     *
     * @param  array<string, string>  $names
     */
    private function withFieldNames(array $names, Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                // "weekdays.0" belongs to the "weekdays" field too.
                collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => [$names[explode('.', $key)[0]] ?? $key => $messages])->all()
            );
        }
    }

    private function resetContactForm(): void
    {
        $this->resetValidation();
        $this->reset('editingContactId', 'contact_name', 'contact_note', 'contactForDebt');
    }

    private function resetDebtForm(): void
    {
        $this->resetValidation();
        $this->reset('editingDebtId', 'contact_id', 'direction', 'principal', 'description', 'account_id', 'started_on', 'due_on',
            'plan', 'installment', 'plan_frequency', 'plan_interval', 'plan_weekdays', 'plan_day', 'first_due_on');
    }

    /**
     * The installment fields, named as the debt Actions expect them.
     *
     * @return array<string, mixed>
     */
    private function planInput(): array
    {
        if ($this->plan !== DebtPlanInput::INSTALLMENTS) {
            return ['plan' => DebtPlanInput::ONE_OFF];
        }

        $frequency = Frequency::tryFrom($this->plan_frequency);

        return [
            'plan' => DebtPlanInput::INSTALLMENTS,
            'installment' => $this->installment,
            'frequency' => $this->plan_frequency,
            'interval' => $frequency === Frequency::EveryNDays ? $this->plan_interval : null,
            'weekdays' => $frequency === Frequency::Weekly ? array_map('intval', $this->plan_weekdays) : null,
            'day_of_month' => $frequency === Frequency::Monthly ? $this->plan_day : null,
            'first_due_on' => $this->first_due_on,
        ];
    }
}; ?>

@php $today = now(auth()->user()->timezone)->toDateString(); @endphp

<div class="mx-auto w-full max-w-3xl space-y-6 pb-24">
    <x-finance.tabs current="finance.debts" />

    {{-- One row: who to show, and Add debt (D-071) --}}
    @php
        $chip = 'inline-flex min-h-9 items-center rounded-full border-2 px-3 text-sm font-bold transition';
        $sides = ['' => __('All'), DebtDirection::OwedToMe->value => __('Owed to me'), DebtDirection::IOwe->value => __('I owe')];
        $withDebts = array_values(array_filter($this->groups, fn (array $group) => $group['debts']->isNotEmpty()));
        $allSquare = $side === '' ? array_values(array_filter($this->groups, fn (array $group) => $group['debts']->isEmpty())) : [];
    @endphp
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Show') }}">
            @foreach ($sides as $value => $label)
                <button type="button" wire:click="$set('side', '{{ $value }}')" aria-pressed="{{ $side === $value ? 'true' : 'false' }}"
                    @class([$chip, 'border-companion bg-companion text-ink' => $side === $value, 'border-line text-muted hover:text-zinc-800 dark:hover:text-white' => $side !== $value])
                    data-test="side-{{ $value === '' ? 'all' : $value }}">{{ $label }}</button>
            @endforeach
        </div>
        <flux:button variant="primary" icon="plus" wire:click="createDebt" data-test="add-debt-button">{{ __('Add debt') }}</flux:button>
    </div>

    {{-- Open debts, one card per person --}}
    @forelse ($withDebts as $group)
        @php $contact = $group['contact']; $net = $group['net']; @endphp
        <section wire:key="contact-{{ $contact->id }}" class="ink-card overflow-hidden" data-test="contact-group">
            <header class="flex items-center gap-3 border-b border-line px-4 py-3">
                <button type="button" wire:click="editContact({{ $contact->id }})" class="min-w-0 flex-1 text-start">
                    <flux:heading level="2" size="lg" class="truncate">{{ $contact->name }}</flux:heading>
                    <flux:text class="text-xs" data-test="contact-net">
                        @if ($net->isZero())
                            {{ __('All square') }}
                        @elseif ($net->isNegative())
                            {{ __('You owe :name :amount', ['name' => $contact->name, 'amount' => money(Money::zero()->subtract($net))]) }}
                        @else
                            {{ __(':name owes you :amount', ['name' => $contact->name, 'amount' => money($net)]) }}
                        @endif
                    </flux:text>
                </button>
                <flux:button size="sm" variant="ghost" icon="plus" wire:click="createDebt({{ $contact->id }})" :aria-label="__('Add a debt with :name', ['name' => $contact->name])" />
            </header>

            <ul class="divide-y divide-line">
                @foreach ($group['debts'] as $debt)
                    @php
                        $paid = $debt->paid();
                        $percent = $debt->principal_cents->cents() > 0 ? (int) floor($paid->cents() * 100 / $debt->principal_cents->cents()) : 0;
                        $overdue = $debt->due_on && $debt->due_on->toDateString() < $today;
                    @endphp
                    <li wire:key="debt-{{ $debt->id }}" class="px-4 py-3">
                        <div class="flex items-start gap-3">
                            <button type="button" wire:click="editDebt({{ $debt->id }})" class="min-w-0 flex-1 space-y-2 text-start">
                                <span class="flex flex-wrap items-center gap-2">
                                    <flux:badge size="sm" :color="$debt->direction === DebtDirection::OwedToMe ? 'green' : 'amber'">
                                        {{ __($debt->direction->label()) }}
                                    </flux:badge>
                                    @if ($debt->description)<span class="break-words text-sm">{{ $debt->description }}</span>@endif
                                </span>

                                {{-- How much is paid so far --}}
                                <span class="block space-y-1">
                                    <span class="block h-2 overflow-hidden rounded-full bg-accent-soft" aria-hidden="true">
                                        <span class="block h-full rounded-full bg-companion" style="width: {{ max($percent, $percent > 0 ? 4 : 0) }}%"></span>
                                    </span>
                                    <span class="block text-xs text-muted tabular-nums" data-test="paid-progress">
                                        {{ __(':paid of :principal paid', ['paid' => money($paid), 'principal' => money($debt->principal_cents)]) }}
                                    </span>
                                </span>

                                <span class="flex flex-wrap items-center gap-2 text-xs">
                                    @if ($debt->installment_cents !== null)
                                        @php
                                            $planRules = app(InstallmentPlan::class)->rulesOf($debt);
                                            $next = app(InstallmentPlan::class)->nextDue($debt, $planRules);
                                        @endphp
                                        <span class="text-muted" data-test="plan-line">
                                            ↻ {{ money($debt->installment_cents) }} · {{ $planRules->last()?->summary() }}
                                            @if ($next)
                                                · <span @class(['font-medium text-red-600 dark:text-red-400' => $next->date < $today])>
                                                    {{ __('next :date (:amount)', ['date' => \Carbon\CarbonImmutable::parse($next->date)->format('M j'), 'amount' => money($next->amount)]) }}
                                                </span>
                                            @endif
                                        </span>
                                    @endif
                                    @if ($debt->due_on)
                                        <span @class([
                                            'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-bold',
                                            'bg-red-500/15 text-red-600 dark:text-red-400' => $overdue,
                                            'bg-accent-soft text-muted' => ! $overdue,
                                        ]) data-test="due-chip">
                                            <flux:icon name="calendar" variant="micro" />
                                            {{ $overdue ? __('Overdue · :date', ['date' => $debt->due_on->format('M j')]) : __('Due :date', ['date' => $debt->due_on->format('D, M j')]) }}
                                        </span>
                                    @endif
                                </span>
                            </button>

                            {{-- What's left, big, with Pay under it --}}
                            <div class="flex shrink-0 flex-col items-end gap-1.5">
                                <span class="text-lg font-black tabular-nums" data-test="debt-left">{{ money($debt->remaining()) }}</span>
                                <span class="-mt-1.5 text-xs text-muted">{{ __('left') }}</span>
                                <div class="flex gap-1">
                                    <flux:button size="sm" variant="primary" wire:click="$dispatch('record-payment', { debtId: {{ $debt->id }} })" data-test="record-payment-{{ $debt->id }}">
                                        {{ __('Pay') }}
                                    </flux:button>
                                    <flux:button size="sm" variant="ghost" :icon="$showPaymentsFor === $debt->id ? 'chevron-up' : 'chevron-down'" wire:click="togglePayments({{ $debt->id }})" :aria-label="__('Payments')" />
                                </div>
                            </div>
                        </div>

                        @if ($showPaymentsFor === $debt->id)
                            @include('partials.finance.debt-payments')
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <div class="ink-card" data-test="empty-state">
            <x-empty-state :message="$this->groups === [] ? __('No debts yet. Tap Add debt when you lend or borrow money.') : __('No open debts. All square!')" />
        </div>
    @endforelse

    {{-- People with nothing open: small, but still tappable to rename or delete --}}
    @if ($allSquare !== [])
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 px-1 text-sm text-muted" data-test="all-square">
            <span>{{ __('All square:') }}</span>
            @foreach ($allSquare as $group)
                <button type="button" wire:click="editContact({{ $group['contact']->id }})" class="font-bold underline-offset-4 hover:underline" wire:key="square-{{ $group['contact']->id }}">{{ $group['contact']->name }}</button>@if (! $loop->last)<span aria-hidden="true">·</span>@endif
            @endforeach
        </p>
    @endif

    {{-- Paid off: their own card, folded (D-071) --}}
    @if ($this->paidOff->isNotEmpty())
        <section class="ink-card overflow-hidden" data-test="paid-off">
            <button type="button" wire:click="$toggle('showPaid')" aria-expanded="{{ $showPaid ? 'true' : 'false' }}"
                class="flex w-full items-center gap-2 px-4 py-3 text-start" data-test="toggle-paid">
                <flux:icon :name="$showPaid ? 'chevron-down' : 'chevron-right'" variant="micro" />
                <flux:heading level="2" size="lg" class="flex-1">{{ __('Paid off') }}</flux:heading>
                <span class="text-sm font-bold tabular-nums text-muted">{{ $this->paidOff->count() }}</span>
            </button>

            @if ($showPaid)
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($this->paidOff as $debt)
                        <li wire:key="paid-{{ $debt->id }}" class="px-4 py-3">
                            <div class="flex items-start gap-3">
                                <button type="button" wire:click="editDebt({{ $debt->id }})" class="min-w-0 flex-1 text-start">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold">{{ $debt->contact->name }}</span>
                                        <flux:badge size="sm" :color="$debt->direction === DebtDirection::OwedToMe ? 'green' : 'amber'">{{ __($debt->direction->label()) }}</flux:badge>
                                    </span>
                                    <span class="mt-1 flex flex-wrap gap-x-2 text-xs text-muted">
                                        @if ($debt->description)<span class="break-words">{{ $debt->description }}</span>@endif
                                        @if ($debt->getAttribute('last_paid_on'))
                                            <span>{{ __('Paid off :date', ['date' => \Carbon\CarbonImmutable::parse($debt->getAttribute('last_paid_on'))->format('M j')]) }}</span>
                                        @endif
                                    </span>
                                </button>
                                <span class="shrink-0 text-sm font-medium tabular-nums">{{ money($debt->principal_cents) }}</span>
                                <flux:button size="sm" variant="ghost" :icon="$showPaymentsFor === $debt->id ? 'chevron-up' : 'chevron-down'" wire:click="togglePayments({{ $debt->id }})" :aria-label="__('Payments')" />
                            </div>

                            @if ($showPaymentsFor === $debt->id)
                                @include('partials.finance.debt-payments')
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- Contact window --}}
    <flux:modal name="contact-form" class="w-full max-w-md">
        <form wire:submit="saveContact" class="space-y-5">
            <flux:heading size="lg">{{ $editingContactId === null ? __('New person') : __('Edit person') }}</flux:heading>
            <flux:input wire:model="contact_name" :label="__('Name')" required />
            <flux:input wire:model="contact_note" :label="__('Note')" :placeholder="__('Optional')" />
            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                @if ($editingContactId !== null)
                    <flux:button variant="danger" wire:click="askDeleteContact({{ $editingContactId }})" data-test="delete-contact-button">{{ __('Delete') }}</flux:button>
                @endif
                <div class="ms-auto flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Delete-contact window (D-040) --}}
    <flux:modal name="delete-contact" class="w-full max-w-md">
        @if ($this->deletingContact)
            @php $name = $this->deletingContact->name; @endphp
            <form wire:submit="deleteContact" class="space-y-5">
                <flux:heading size="lg">{{ __('Delete :name?', ['name' => $name]) }}</flux:heading>

                @if ($this->deletingHasOpenDebts)
                    <flux:callout variant="danger" icon="exclamation-triangle">
                        {{ __(':name still has open debts. Deleting will also remove ALL their debts, payments and money movements, as if they never existed. Your balances will change. You can restore them later.', ['name' => $name]) }}
                    </flux:callout>
                    <flux:input wire:model="confirm_name" :label="__('Type :name to confirm', ['name' => $name])" autocomplete="off" data-test="confirm-name-input" />
                @else
                    <flux:text>{{ __(':name will be hidden. Settled debts stay in your history.', ['name' => $name]) }}</flux:text>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger" data-test="confirm-delete-contact-button">{{ __('Delete') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>

    {{-- Debt window --}}
    <flux:modal name="debt-form" class="w-full max-w-md">
        <form wire:submit="saveDebt" class="space-y-5">
            <flux:heading size="lg">{{ $editingDebtId === null ? __('Add debt') : __('Edit debt') }}</flux:heading>

            @if ($this->contacts->isEmpty())
                <flux:callout variant="warning" icon="exclamation-triangle">{{ __('Add a contact first.') }}</flux:callout>
            @else
                <flux:select wire:model.live="contact_id" :label="__('Person')" :placeholder="__('Choose a person')" data-test="debt-contact">
                    @foreach ($this->contacts as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                    <flux:select.option value="new">{{ __('+ New person…') }}</flux:select.option>
                </flux:select>

                <flux:radio.group wire:model="direction" :label="__('Who owes whom?')">
                    <flux:radio value="owed_to_me" :label="__('They owe me (I lent money)')" />
                    <flux:radio value="i_owe" :label="__('I owe them (I borrowed money)')" />
                </flux:radio.group>

                <flux:input wire:model="principal" :label="__('Amount')" inputmode="decimal" placeholder="0.00" required />
                <flux:input wire:model="description" :label="__('What for')" :placeholder="__('Optional, e.g. Concert ticket')" />

                <flux:select wire:model="account_id" :label="__('Account')" :description="__('Where the money left or came in. Leave empty for a debt from before Synop.')">
                    <flux:select.option value="">{{ __('No account (no money moved)') }}</flux:select.option>
                    @foreach ($this->accounts as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model.live.blur="started_on" type="date" :label="__('Date')" required />

                <flux:radio.group wire:model.live="plan" :label="__('Paid back in')" variant="segmented">
                    <flux:radio value="one_off" :label="__('One payment')" />
                    <flux:radio value="installments" :label="__('Installments')" />
                </flux:radio.group>

                @if ($plan === 'installments')
                    <div class="space-y-4 rounded-2xl border-2 border-line p-4" data-test="plan-section">
                        <flux:input wire:model.live.blur="installment" :label="__('Each payment')" inputmode="decimal" placeholder="0.00" />

                        <flux:select wire:model.live="plan_frequency" :label="__('How often')">
                            <flux:select.option value="monthly">{{ __('Once a month') }}</flux:select.option>
                            <flux:select.option value="weekly">{{ __('On certain weekdays') }}</flux:select.option>
                            <flux:select.option value="every_n_days">{{ __('Every few days') }}</flux:select.option>
                        </flux:select>

                        @if ($plan_frequency === 'every_n_days')
                            <flux:input wire:model.live.blur="plan_interval" type="number" min="2" max="365" :label="__('Every how many days?')" />
                        @elseif ($plan_frequency === 'weekly')
                            <flux:checkbox.group wire:model.live="plan_weekdays" :label="__('On')" class="flex flex-wrap gap-x-4 gap-y-2">
                                @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $value => $name)
                                    <flux:checkbox :value="(string) $value" :label="__($name)" />
                                @endforeach
                            </flux:checkbox.group>
                        @else
                            <flux:input wire:model.live.blur="plan_day" type="number" min="1" max="31" :label="__('Day of the month')"
                                :description="__('29–31 fall on the last day of shorter months.')" />
                        @endif

                        <flux:input wire:model.live.blur="first_due_on" type="date" :label="__('First payment due')" />

                        @if ($this->planPreview)
                            <flux:text class="text-sm font-medium" data-test="plan-preview">
                                → {{ trans_choice(':count payment|:count payments', $this->planPreview['count']) }},
                                {{ __('last on :date', ['date' => \Carbon\CarbonImmutable::parse($this->planPreview['last'])->format('M j, Y')]) }}
                            </flux:text>
                        @endif
                    </div>
                @else
                    <flux:input wire:model="due_on" type="date" :label="__('Due')" :description="__('Optional')" />
                @endif
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                @if ($editingDebtId !== null)
                    <flux:button variant="danger" x-on:click="$flux.modal(\'confirm-delete-debt\').show()" data-test="delete-debt-button">
                        {{ __('Delete') }}
                    </flux:button>
                @endif
                <div class="ms-auto flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    @if ($this->contacts->isNotEmpty())
                        <flux:button type="submit" variant="primary" data-test="save-debt-button">{{ __('Save') }}</flux:button>
                    @endif
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Styled delete confirms, not the browser's popup (D-069) --}}
    <flux:modal name="confirm-delete-debt" class="w-full max-w-sm">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Delete this debt?') }}</flux:heading>
                <flux:text>{{ __('Its payments and money movements are removed too.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="deleteDebt" data-test="confirm-delete-debt">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="confirm-delete-payment" class="w-full max-w-sm">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Delete this payment?') }}</flux:heading>
                <flux:text>{{ __('Its money movement is removed too, and the debt goes back up.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                @if ($confirmPaymentId)
                    <flux:button variant="danger" wire:click="deletePayment({{ $confirmPaymentId }})" data-test="confirm-delete-payment">{{ __('Delete') }}</flux:button>
                @endif
            </div>
        </div>
    </flux:modal>

    <livewire:finance.record-payment />
    <x-finance.record-button />
</div>
