{{--
    The payments under a debt on the Debts page, open or paid off (D-071).
    Uses the page's $this->payments; delete goes through the styled confirm.
--}}
<ul class="mt-3 space-y-2 rounded-2xl bg-accent-soft/50 p-3 text-sm" data-test="payments-list">
    @forelse ($this->payments as $payment)
        <li wire:key="payment-{{ $payment->id }}" class="flex items-center gap-2">
            <span class="flex-1">
                {{ $payment->paid_on->format('M j, Y') }} · {{ $payment->account->name }}
                @if ($payment->note)<span class="text-muted"> · {{ $payment->note }}</span>@endif
            </span>
            <span class="tabular-nums">{{ money($payment->amount_cents) }}</span>
            <flux:button size="xs" variant="ghost" icon="trash" wire:click="askDeletePayment({{ $payment->id }})" :aria-label="__('Delete payment')" />
        </li>
    @empty
        <li class="text-muted">{{ __('No payments yet.') }}</li>
    @endforelse
</ul>
