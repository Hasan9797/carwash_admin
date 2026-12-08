@props([
    'nameFrom' => 'date_from',
    'nameTo' => 'date_to',
    'from' => null,
    'to' => null,
    'placeholder' => 'Sanani tanlang',
    'label' => null,
    'id' => null,
])

@php
    $fromValue = is_string($from) ? trim($from) : '';
    $toValue = is_string($to) ? trim($to) : '';

    $formatDisplay = static function (?string $date): string {
        if (! $date) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($date)->format('d.m.Y');
        } catch (\Throwable) {
            return '';
        }
    };

    $formattedFrom = $formatDisplay($fromValue);
    $formattedTo = $formatDisplay($toValue);

    if ($formattedFrom !== '' && $formattedTo !== '') {
        $displayValue = $formattedFrom.' — '.$formattedTo;
    } elseif ($formattedFrom !== '') {
        $displayValue = $formattedFrom;
    } elseif ($formattedTo !== '') {
        $displayValue = $formattedTo;
    } else {
        $displayValue = '';
    }

    $inputId = $id ?? ($nameFrom.'_range_picker');
@endphp

@once
    @push('styles')
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    @endpush

    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.js"></script>
    @endpush
@endonce

<div
    class="min-w-0 space-y-1.5"
    data-date-range-picker
    data-from="{{ $fromValue }}"
    data-to="{{ $toValue }}"
>
    @if($label)
        <label for="{{ $inputId }}" class="block text-xs font-medium text-content">
            {{ $label }}
        </label>
    @endif

    <input type="hidden" name="{{ $nameFrom }}" value="{{ $fromValue }}" data-range-from>
    <input type="hidden" name="{{ $nameTo }}" value="{{ $toValue }}" data-range-to>

    <div class="relative flex min-w-0 items-center">
        <span class="pointer-events-none absolute left-3 z-10 text-muted">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
        </span>

        <input
            type="text"
            id="{{ $inputId }}"
            placeholder="{{ $placeholder }}"
            value="{{ $displayValue }}"
            autocomplete="off"
            readonly
            data-range-display
            {{ $attributes->merge([
                'class' => 'min-w-0 h-[38px] w-full rounded-lg border border-border bg-surface pl-10 pr-14 py-2 text-sm text-content placeholder:text-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 cursor-pointer'
            ]) }}
        />

        <button
            type="button"
            data-range-clear
            aria-label="{{ __('common.clear') }}"
            title="{{ __('common.clear') }}"
            class="absolute right-1.5 inline-flex h-9 w-9 items-center justify-center rounded-md text-muted hover:text-danger hover:bg-danger-soft transition-colors cursor-pointer {{ $displayValue !== '' ? '' : 'hidden' }}"
        >
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>
</div>
