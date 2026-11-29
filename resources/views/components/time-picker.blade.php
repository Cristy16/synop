{{--
    <x-time-picker wire:model="dose_time" :label="__('Time')" />

    An alarm-clock style time picker (D-076). The field looks like any other input (D-077); tapping
    it opens a window with hour, minute and AM/PM wheels (scroll or tap; arrow keys
    move a focused wheel) and quick picks. The value is "HH:MM" in 24-hour time, as
    the Actions expect; '' when not set (only if `clearable`).
    `compact`: one row, the label on the left and a small time button on the right.
--}}
@props([
    'label' => null,
    'description' => null,
    'placeholder' => null,
    'clearable' => false,
    'compact' => false,
    'quick' => ['06:00', '07:00', '08:00', '12:00', '18:00', '21:00', '22:00'],
])

@php
    $wireModel = $attributes->whereStartsWith('wire:model')->first();
    $hasError = $wireModel && $errors->has($wireModel);
@endphp

<div
    x-data="{
        value: '',
        open: false,
        hour: 7, minute: 0, pm: false,
        itemHeight: 40,
        init() { this.$watch('open', (v) => { if (! v) this.$refs.dialog.close(); }); },
        parse(v) {
            const m = /^(\d{1,2}):(\d{2})/.exec(v || '');
            const h = m ? Math.min(23, +m[1]) : 7, min = m ? Math.min(59, +m[2]) : 0;
            return { hour: ((h + 11) % 12) + 1, minute: min, pm: h >= 12 };
        },
        to24(hour, minute, pm) { const h = (hour % 12) + (pm ? 12 : 0); return String(h).padStart(2, '0') + ':' + String(minute).padStart(2, '0'); },
        label(v) {
            if (! v) return '';
            const t = this.parse(v);
            return t.hour + ':' + String(t.minute).padStart(2, '0') + ' ' + (t.pm ? 'PM' : 'AM');
        },
        show() {
            Object.assign(this, this.parse(this.value));
            this.open = true;
            this.$refs.dialog.showModal();
            this.$nextTick(() => this.center(false));
        },
        center(smooth = true) {
            const go = (ref, index) => ref.scrollTo({ top: index * this.itemHeight, behavior: smooth ? 'smooth' : 'instant' });
            go(this.$refs.hours, this.hour - 1);
            go(this.$refs.minutes, this.minute);
            go(this.$refs.ampm, this.pm ? 1 : 0);
        },
        settle(ref, kind) {
            const index = Math.round(ref.scrollTop / this.itemHeight);
            if (kind === 'hour') this.hour = Math.min(12, Math.max(1, index + 1));
            if (kind === 'minute') this.minute = Math.min(59, Math.max(0, index));
            if (kind === 'ampm') this.pm = index >= 1;
        },
        step(kind, by) {
            if (kind === 'hour') this.hour = ((this.hour - 1 + by + 12) % 12) + 1;
            if (kind === 'minute') this.minute = (this.minute + by + 60) % 60;
            if (kind === 'ampm') this.pm = ! this.pm;
            this.center();
        },
        pick(v) { Object.assign(this, this.parse(v)); this.center(); },
        set() { this.value = this.to24(this.hour, this.minute, this.pm); this.open = false; },
        clear() { this.value = ''; this.open = false; },
    }"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
    {{ $attributes->whereDoesntStartWith('wire:model')->class($compact ? '' : 'space-y-2') }}
    data-time-picker
>
    @if ($compact)
        <div class="flex items-center justify-between gap-3">
            @if ($label)
                <span class="flex min-w-0 items-center gap-2 text-sm font-bold">
                    <flux:icon name="bell" variant="mini" class="shrink-0 text-muted" />
                    <span class="truncate">{{ $label }}</span>
                </span>
            @endif
            <button
                type="button"
                x-on:click="show()"
                @class([
                    'flex shrink-0 items-center gap-1.5 rounded-full border-2 bg-card px-3 py-1 text-sm font-bold tabular-nums transition hover:border-zinc-400 focus:border-companion focus:outline-none',
                    'border-red-500' => $hasError,
                    'border-line' => ! $hasError,
                ])
                data-test="time-picker-button"
            >
                <flux:icon name="clock" variant="micro" class="text-muted" />
                <span x-text="label(value) || @js($placeholder ?? __('Set a time'))" x-bind:class="value ? '' : 'text-muted'"></span>
            </button>
        </div>
    @else
    @if ($label)
        <flux:label>{{ $label }}</flux:label>
    @endif

    <button
        type="button"
        x-on:click="show()"
        @class([
            'flex min-h-11 w-full items-center gap-2 rounded-2xl border-2 bg-card px-3.5 py-2 text-start transition-colors hover:border-zinc-400 focus:border-companion focus:outline-none',
            'border-red-500' => $hasError,
            'border-line' => ! $hasError,
        ])
        data-test="time-picker-button"
    >
        <flux:icon name="clock" variant="mini" class="text-muted" />
        <span class="flex-1 text-base font-semibold tabular-nums" x-text="label(value) || @js($placeholder ?? __('Set a time'))"
            x-bind:class="value ? '' : 'font-medium text-muted'"></span>
        <flux:icon name="chevron-down" variant="micro" class="text-muted" />
    </button>
    @endif

    @if ($description)
        <flux:text class="text-xs">{{ $description }}</flux:text>
    @endif
    @if ($wireModel)
        <flux:error :name="$wireModel" />
    @endif

    {{-- The clock window --}}
    <dialog x-ref="dialog" x-on:close="open = false" x-on:click.self="open = false"
        class="m-auto w-[min(22rem,calc(100vw-2rem))] rounded-[1.75rem] border-2 border-line bg-card p-5 text-ink shadow-2xl backdrop:bg-black/50 dark:text-paper"
        aria-label="{{ $label ?? __('Choose a time') }}">
        <div class="space-y-4">
            <p class="text-center text-5xl font-black tabular-nums" aria-live="polite" data-test="time-picker-readout"
                x-text="label(to24(hour, minute, pm))"></p>

            {{-- Wheels: the middle row is the choice --}}
            <div class="relative grid grid-cols-[1fr_auto_1fr_1fr] items-center gap-1">
                <div class="pointer-events-none absolute inset-x-0 top-1/2 h-10 -translate-y-1/2 rounded-xl bg-accent-soft" aria-hidden="true"></div>

                @foreach ([['hours', 'hour', range(1, 12), __('Hour')], null, ['minutes', 'minute', range(0, 59), __('Minute')], ['ampm', 'ampm', ['AM', 'PM'], __('AM or PM')]] as $wheel)
                    @if ($wheel === null)
                        <span class="relative text-2xl font-black" aria-hidden="true">:</span>
                        @continue
                    @endif
                    @php [$ref, $kind, $values, $wheelLabel] = $wheel; @endphp
                    <div
                        x-ref="{{ $ref }}"
                        x-on:scroll.debounce.120ms="settle($el, '{{ $kind }}')"
                        x-on:keydown.arrow-up.prevent="step('{{ $kind }}', -1)"
                        x-on:keydown.arrow-down.prevent="step('{{ $kind }}', 1)"
                        tabindex="0"
                        role="listbox"
                        aria-label="{{ $wheelLabel }}"
                        class="relative h-[200px] snap-y snap-mandatory overflow-y-auto py-[80px] [scrollbar-width:none] focus:outline-none focus-visible:ring-2 focus-visible:ring-companion rounded-xl [&::-webkit-scrollbar]:hidden"
                        data-test="wheel-{{ $kind }}"
                    >
                        @foreach ($values as $i => $item)
                            @php
                                $selected = match ($kind) {
                                    'hour' => "hour === {$item}",
                                    'minute' => "minute === {$item}",
                                    default => $i === 0 ? '! pm' : 'pm',
                                };
                                $onClick = match ($kind) {
                                    'hour' => "hour = {$item}; center()",
                                    'minute' => "minute = {$item}; center()",
                                    default => 'pm = '.($i === 0 ? 'false' : 'true').'; center()',
                                };
                            @endphp
                            <button type="button" role="option" tabindex="-1"
                                x-on:click="{{ $onClick }}"
                                x-bind:aria-selected="({{ $selected }}) ? 'true' : 'false'"
                                x-bind:class="({{ $selected }}) ? 'text-2xl font-black' : 'text-lg text-muted'"
                                class="flex h-10 w-full snap-center items-center justify-center tabular-nums transition">
                                {{ $kind === 'minute' ? str_pad((string) $item, 2, '0', STR_PAD_LEFT) : $item }}
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </div>

            {{-- Quick picks --}}
            <div class="flex flex-wrap justify-center gap-1.5" role="group" aria-label="{{ __('Quick picks') }}">
                @foreach ($quick as $time)
                    <button type="button" x-on:click="pick(@js($time))"
                        class="rounded-full border-2 border-line px-3 py-1 text-xs font-bold text-muted transition hover:text-zinc-800 dark:hover:text-white"
                        x-text="label(@js($time))"></button>
                @endforeach
            </div>

            <div class="flex items-center justify-between gap-2 pt-1">
                @if ($clearable)
                    <flux:button variant="ghost" size="sm" x-on:click="clear()" data-test="time-picker-clear">{{ __('Turn off') }}</flux:button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <flux:button variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</flux:button>
                    <flux:button variant="primary" x-on:click="set()" data-test="time-picker-set">{{ __('Set') }}</flux:button>
                </div>
            </div>
        </div>
    </dialog>
</div>
