@props([
    'name',
    'options',
    'label' => null,
    'selected' => '',
])

@php
    $options = array_map(
        fn (array $option): array => [
            'value' => (string) $option['value'],
            'label' => (string) $option['label'],
        ],
        $options,
    );
    $selectedValue = (string) ($selected ?? '');
    $selectedOption = collect($options)->first(
        fn (array $option): bool => $option['value'] === $selectedValue,
    ) ?? $options[0] ?? ['value' => '', 'label' => ''];
    $selectedValue = $selectedOption['value'];
@endphp

<div
    x-data="{
        open: false,
        value: @js($selectedValue),
        options: @js($options),
        get selectedOption() {
            return this.options.find((option) => option.value === this.value) ?? this.options[0];
        },
        select(option) {
            this.value = option.value;
            this.open = false;
            this.$nextTick(() => this.$refs.trigger.focus());
        },
    }"
    @keydown.escape.window="open = false"
    @click.outside="open = false"
    class="relative min-w-0 w-full"
>
    @if($label)
        <label id="filter-select-{{ $name }}-label" for="filter-select-{{ $name }}" class="mb-1.5 block text-xs font-medium text-content">
            {{ $label }}
        </label>
    @endif

    <input type="hidden" name="{{ $name }}" :value="value">

    <button
        id="filter-select-{{ $name }}"
        x-ref="trigger"
        type="button"
        @click="open = !open"
        :aria-expanded="open.toString()"
        aria-haspopup="listbox"
        aria-controls="filter-select-{{ $name }}-menu"
        @if($label)
            aria-labelledby="filter-select-{{ $name }}-label"
        @endif
        class="flex h-[38px] w-full items-center justify-between gap-3 rounded-lg border border-border bg-surface px-4 text-left text-sm text-content transition-colors hover:bg-surface-2 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
    >
        <span class="truncate" x-text="selectedOption.label">{{ $selectedOption['label'] }}</span>
        <svg
            class="h-4 w-4 shrink-0 text-muted transition-transform duration-200"
            :class="open ? 'rotate-180' : ''"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
        >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
        </svg>
    </button>

    <div
        id="filter-select-{{ $name }}-menu"
        x-show="open"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-1"
        role="listbox"
        style="display: none;"
        class="absolute left-0 top-full z-50 mt-1.5 max-h-60 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white py-1.5 text-slate-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100"
    >
        <template x-for="option in options" :key="option.value">
            <button
                type="button"
                role="option"
                :aria-selected="(value === option.value).toString()"
                @click="select(option)"
                :class="value === option.value ? 'bg-blue-50 text-blue-700 dark:bg-gray-700 dark:text-white' : 'hover:bg-slate-50 dark:hover:bg-gray-700'"
                class="flex w-full items-center justify-between gap-3 px-3.5 py-2.5 text-left text-sm focus:outline-none focus:bg-slate-50 dark:focus:bg-gray-700"
            >
                <span class="truncate" x-text="option.label"></span>
                <svg
                    x-show="value === option.value"
                    class="h-4 w-4 shrink-0 text-blue-600 dark:text-blue-300"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                </svg>
            </button>
        </template>
    </div>
</div>
