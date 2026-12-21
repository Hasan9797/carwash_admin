@props([
    'percent',
    'washersShare',
    'ownerProfit',
    'washersLabel',
    'ownerLabel',
    'color' => 'warning',
])

@php
    $colorClasses = match ($color) {
        'emerald', 'green', 'success' => 'bg-success-soft text-success border-success/30',
        'amber', 'yellow', 'warning' => 'bg-warning-soft text-warning border-warning/30',
        'indigo', 'info' => 'bg-info-soft text-info border-info/30',
        'rose', 'red', 'danger' => 'bg-danger-soft text-danger border-danger/30',
        default => 'bg-primary-soft text-primary border-primary/30',
    };
@endphp

<div class="bg-surface rounded-xl shadow-sm border border-border p-6 flex items-start justify-between gap-4 text-content">
    <div class="flex-1 min-w-0 space-y-2">
        <div>
            <p class="text-xs font-medium uppercase tracking-wider text-muted">{{ $washersLabel }} ({{ $percent }}%)</p>
            <p class="text-lg font-bold text-content">{{ format_money($washersShare) }}</p>
        </div>
        <div class="pt-2 border-t border-border/60">
            <p class="text-xs font-medium uppercase tracking-wider text-muted">{{ $ownerLabel }} ({{ 100 - $percent }}%)</p>
            <p class="text-lg font-bold text-success">{{ format_money($ownerProfit) }}</p>
        </div>
    </div>
    <div class="w-12 h-12 rounded-xl flex items-center justify-center border shrink-0 {{ $colorClasses }}">
        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
        </svg>
    </div>
</div>
