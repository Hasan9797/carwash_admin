<x-app-layout :breadcrumbs="[
    ['label' => __('common.dashboard'), 'url' => route('dashboard')],
    ['label' => __('common.orders')],
]">
    <x-slot name="header">
        {{ __('common.orders') }}
    </x-slot>

    <!-- Yuqori qism: Sarlavha va Yangi zakaz tugmasi -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold text-content">{{ __('orders.list_title') }}</h2>
            <p class="text-xs text-muted">{{ __('orders.list_subtitle') }}</p>
        </div>
        @if(auth()->user()?->isOperator())
            <div>
                <a href="{{ route('orders.create') }}">
                    <x-button variant="primary" class="gap-2">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ __('orders.open_new_order') }}</span>
                    </x-button>
                </a>
            </div>
        @endif
    </div>

    <!-- Filtr paneli -->
    <x-card>
        @php
            $canFilterRegion = ! auth()->user()?->isOperator();
            $hasActiveOrdersFilter = collect(['search', 'status', 'category_id', 'washer_id', 'region_id', 'date_from', 'date_to'])
                ->contains(fn ($key) => request()->filled($key));
        @endphp
        <form method="GET" action="{{ route('orders.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 {{ $canFilterRegion ? 'xl:grid-cols-7' : 'xl:grid-cols-6' }} gap-3">
            <div>
                <x-input 
                    name="search" 
                    placeholder="{{ __('orders.search_placeholder') }}" 
                    value="{{ request('search') }}"
                />
            </div>
            <div>
                <x-select name="status">
                    <option value="">{{ __('common.all_statuses') }}</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st->value }}" {{ (string) request('status') === (string) $st->value ? 'selected' : '' }}>
                            {{ $st->label() }}
                        </option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <x-select name="category_id">
                    <option value="">{{ __('common.all_services') }}</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ (string) request('category_id') === (string) $cat->id ? 'selected' : '' }}>
                            {{ $cat->name }}
                        </option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <x-select name="washer_id">
                    <option value="">{{ __('common.all_washers') }}</option>
                    @foreach($washers as $w)
                        <option value="{{ $w->id }}" {{ (string) request('washer_id') === (string) $w->id ? 'selected' : '' }}>
                            {{ $w->name }}
                        </option>
                    @endforeach
                </x-select>
            </div>
            @if($canFilterRegion)
                <div>
                    <x-select name="region_id">
                        <option value="">{{ __('common.all_branches') }}</option>
                        @foreach($regions as $reg)
                            <option value="{{ $reg->id }}" {{ (string) request('region_id') === (string) $reg->id ? 'selected' : '' }}>
                                {{ $reg->name }}
                            </option>
                        @endforeach
                    </x-select>
                </div>
            @endif
            <div class="sm:col-span-2 lg:col-span-2 xl:col-span-2 flex items-center gap-2">
                <div class="flex-1 min-w-0">
                    <x-date-range-picker
                        name-from="date_from"
                        name-to="date_to"
                        :from="request('date_from')"
                        :to="request('date_to')"
                        placeholder="Sanani tanlang"
                    />
                </div>
                <x-button type="submit" variant="secondary" class="h-[38px] px-3 shrink-0">
                    <svg class="w-4 h-4 text-content" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </x-button>
                @if($hasActiveOrdersFilter)
                    <a href="{{ route('orders.index') }}" class="p-2 text-muted hover:text-danger rounded-lg hover:bg-danger-soft shrink-0" title="{{ __('common.clear') }}">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </a>
                @endif
            </div>
        </form>
    </x-card>

    <!-- Zakazlar jadvali -->
    <x-card class="p-0">
        <x-table :empty="$orders->isEmpty()" emptyText="{{ __('orders.empty_orders') }}">
            <x-slot name="head">
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">{{ __('orders.car_number') }}</th>
                <th class="px-4 py-3">{{ __('orders.service_type') }}</th>
                <th class="px-4 py-3">{{ __('common.price') }}</th>
                <th class="px-4 py-3">{{ __('common.users') }}</th>
                <th class="px-4 py-3">{{ __('common.branches') }}</th>
                <th class="px-4 py-3">{{ __('common.status') }}</th>
                <th class="px-4 py-3">{{ __('common.date') }}</th>
                @if(auth()->user()?->isOperator())
                    <th class="px-4 py-3 text-right">{{ __('common.actions') }}</th>
                @endif
            </x-slot>

            @foreach($orders as $order)
                <tr class="hover:bg-table-hover transition-colors">
                    <td class="px-4 py-3 text-xs font-semibold text-muted">#{{ $order->id }}</td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center font-mono font-bold tracking-wider px-2 py-0.5 rounded bg-surface-2 text-content text-xs border border-border shadow-2xs">
                                {{ $order->plate_number }}
                            </span>
                            @if($order->car_id)
                                <span class="text-xs text-primary" title="{{ __('cars.camera_info') }}">
                                    <svg class="w-4 h-4 inline" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                    </svg>
                                </span>
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-3 font-medium text-content">{{ $order->category->name }}</td>
                    <td class="px-4 py-3 font-semibold text-content whitespace-nowrap">{{ format_money($order->price) }}</td>
                    <td class="px-4 py-3 text-xs text-muted">
                        <p><span class="text-muted/70">{{ __('orders.washer') }}:</span> <strong class="text-content">{{ $order->washer_display_name }}</strong></p>
                        <p><span class="text-muted/70">{{ __('orders.operator') }}:</span> <span class="text-content">{{ $order->operator->name }}</span></p>
                    </td>
                    <td class="px-4 py-3 text-xs text-content">{{ $order->region->name }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border {{ $order->status->badgeClass() }}">
                            {{ $order->status->label() }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-xs text-muted whitespace-nowrap">
                        <p>{{ format_datetime($order->created_at) }}</p>
                        @if($order->finished_at)
                            <p class="text-[11px] text-success font-medium">{{ __('orders.finish_washing') }}: {{ format_datetime($order->finished_at, 'HH:mm') }}</p>
                        @endif
                    </td>
                    @if(auth()->user()?->isOperator())
                        <td class="px-4 py-3 text-right">
                            <!-- Status o'zgartirish tezkor tugmalari -->
                            <div class="flex items-center justify-end gap-1.5">
                                @if($order->status === \App\Enums\OrderStatus::NEW)
                                    <form method="POST" action="{{ route('orders.status', $order->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ \App\Enums\OrderStatus::IN_PROGRESS->value }}">
                                        <x-button type="submit" variant="secondary" size="sm" class="text-warning hover:bg-warning-soft hover:border-warning/30">
                                            {{ __('orders.start_washing') }}
                                        </x-button>
                                    </form>
                                @elseif($order->status === \App\Enums\OrderStatus::IN_PROGRESS)
                                    <form method="POST" action="{{ route('orders.status', $order->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ \App\Enums\OrderStatus::DONE->value }}">
                                        <x-button type="submit" variant="success" size="sm">
                                            {{ __('orders.finish_washing') }}
                                        </x-button>
                                    </form>
                                @endif

                                @if($order->status !== \App\Enums\OrderStatus::DONE && $order->status !== \App\Enums\OrderStatus::CANCELLED)
                                    <form method="POST" action="{{ route('orders.status', $order->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ \App\Enums\OrderStatus::CANCELLED->value }}">
                                        <button type="submit" class="p-1.5 text-muted hover:text-danger rounded-lg hover:bg-danger-soft transition-colors" title="{{ __('orders.cancel_order') }}">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        </x-table>

        <!-- Pagination -->
        @if($orders->hasPages())
            <div class="px-6 py-4 border-t border-border">
                {{ $orders->withQueryString()->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
