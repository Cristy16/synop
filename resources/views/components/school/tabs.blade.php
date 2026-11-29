{{--
    The section cards (D-074) shared by the School pages (D-048), with the semester picker.
    Pages pass their own route name and the semester shown; the picker sets the
    page's `semester` property (kept in the address bar).
--}}
@props(['current', 'semester' => null, 'semesters' => collect(), 'picker' => true])

@php
    // Section cards (D-074): route => [label, icon]. Links keep the semester shown.
    $sections = collect([
        'school.courses' => [__('Courses'), 'book-open'],
        'school.activities' => [__('Activities'), 'clipboard-document-check'],
        'school.semesters' => [__('Semesters'), 'calendar-days'],
    ])->map(fn (array $tab, string $route) => [
        'route' => $route, 'label' => $tab[0], 'icon' => $tab[1],
        'href' => route($route, $semester ? ['semester' => $semester->id] : []),
    ])->values()->all();
@endphp

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('School') }}</flux:heading>
        @if ($picker && $semesters->isNotEmpty())
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="semester" :aria-label="__('Semester')" data-test="semester-picker">
                    @foreach ($semesters as $option)
                        <flux:select.option :value="$option->id">
                            {{ $option->name }}@if ($option->is_active) · {{ __('active') }}@elseif ($option->isArchived()) · {{ __('archived') }}@endif
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <x-section-cards :items="$sections" :current="$current" :label="__('School sections')" />
</div>
