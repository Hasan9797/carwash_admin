<x-app-layout :breadcrumbs="[
    ['label' => __('common.dashboard'), 'url' => route('dashboard')],
    ['label' => __('common.system_administration')],
    ['label' => __('common.users')],
]">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold text-content">{{ __('users.list_title') }}</h2>
            <p class="text-xs text-muted">{{ __('users.list_subtitle') }}</p>
        </div>
        <div>
            <a href="{{ route('users.create') }}">
                <x-button variant="primary" class="gap-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>{{ __('users.new_user') }}</span>
                </x-button>
            </a>
        </div>
    </div>

    <!-- Filtr -->
    <x-card class="overflow-visible">
        <form method="GET" action="{{ route('users.index') }}" class="grid grid-cols-1 {{ auth()->user()->isAdmin() ? 'sm:grid-cols-4' : 'sm:grid-cols-2' }} gap-3">
            <div>
                <x-input name="search" placeholder="{{ __('users.search_placeholder') }}" value="{{ request('search') }}" />
            </div>
            @if(auth()->user()->isAdmin())
                @php
                    $roleFilterOptions = collect($roles)
                        ->map(fn ($role) => ['value' => (string) $role->value, 'label' => $role->label()])
                        ->prepend(['value' => '', 'label' => __('common.all_roles')])
                        ->all();
                    $regionFilterOptions = collect($regions)
                        ->map(fn ($region) => ['value' => (string) $region->id, 'label' => $region->name])
                        ->prepend(['value' => '', 'label' => __('common.all_branches')])
                        ->all();
                @endphp
                <div>
                    <x-filter-select name="role" :options="$roleFilterOptions" :selected="request('role')" />
                </div>
                <div>
                    <x-filter-select name="region_id" :options="$regionFilterOptions" :selected="request('region_id')" />
                </div>
            @endif
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="secondary" class="w-full">{{ __('common.filter') }}</x-button>
                @if(request()->hasAny(['search', 'role', 'region_id']))
                    <a href="{{ route('users.index') }}" class="p-2 text-muted hover:text-danger rounded-lg hover:bg-danger-soft transition-colors" title="{{ __('common.clear') }}">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </a>
                @endif
            </div>
        </form>
    </x-card>

    <!-- Jadval -->
    <x-card class="p-0">
        <x-table :empty="$users->isEmpty()" emptyText="{{ __('users.empty_users') }}">
            <x-slot name="head">
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">{{ __('common.name') }}</th>
                <th class="px-4 py-3">{{ __('users.email') }}</th>
                <th class="px-4 py-3">{{ __('users.role') }}</th>
                <th class="px-4 py-3">{{ __('users.phone') }}</th>
                <th class="px-4 py-3">{{ __('users.chat_id') }}</th>
                @if(auth()->user()->isAdmin())
                    <th class="px-4 py-3">{{ __('users.telegram_access') }}</th>
                @endif
                <th class="px-4 py-3">{{ __('reports.branch_select') }}</th>
                <th class="px-4 py-3">{{ __('common.status') }}</th>
                <th class="px-4 py-3 text-right">{{ __('common.actions') }}</th>
            </x-slot>

            @foreach($users as $u)
                <tr class="hover:bg-table-hover transition-colors">
                    <td class="px-4 py-3 text-xs text-muted">#{{ $u->id }}</td>
                    <td class="px-4 py-3 font-semibold text-content">{{ $u->name }}</td>
                    <td class="px-4 py-3 text-sm text-muted">{{ $u->email ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <x-badge :color="$u->isAdmin() ? 'red' : ($u->isOperator() ? 'green' : 'blue')">
                            {{ $u->role->label() }}
                        </x-badge>
                    </td>
                    <td class="px-4 py-3 text-xs text-muted">
                        {{ format_phone($u->phone) ?: '—' }}
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-muted whitespace-nowrap">
                        {{ $u->chat_id ?? '—' }}
                    </td>
                    @if(auth()->user()->isAdmin())
                        <td class="px-4 py-3">
                            @if($u->isAdmin())
                                <form method="POST" action="{{ route('users.telegram-access', $u) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button
                                        type="submit"
                                        class="inline-flex min-h-11 items-center rounded-lg border px-3 py-2 text-xs font-semibold transition-colors {{ $u->telegram_allowed ? 'border-success/30 bg-success-soft text-success hover:bg-success/10' : 'border-danger/30 bg-danger-soft text-danger hover:bg-danger/10' }}"
                                    >
                                        {{ $u->telegram_allowed ? __('users.telegram_access_allowed') : __('users.telegram_access_denied') }}
                                    </button>
                                </form>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    @endif
                    <td class="px-4 py-3 text-xs text-muted">{{ $u->region?->name ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border {{ $u->is_active ? 'bg-success-soft text-success border-success/30' : 'bg-danger-soft text-danger border-danger/30' }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $u->is_active ? 'bg-success' : 'bg-danger' }}"></span>
                            {{ $u->is_active ? __('common.active') : __('common.inactive') }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex items-center justify-end gap-2">
                            <a href="{{ route('users.edit', $u->id) }}" class="p-1.5 text-muted hover:text-primary rounded-lg hover:bg-surface-2 transition-colors" title="{{ __('common.edit') }}">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </a>
                            @if(auth()->id() !== $u->id)
                                <button 
                                    type="button" 
                                    @click="$dispatch('open-delete-modal', { action: @js(route('users.destroy', $u->id)), title: @js(__('users.delete_user_title')), message: @js(__('users.delete_user_confirm', ['name' => $u->name])) })"
                                    class="p-1.5 text-muted hover:text-danger rounded-lg hover:bg-danger-soft transition-colors" 
                                    title="{{ __('common.delete') }}"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>

        @if($users->hasPages())
            <div class="px-6 py-4 border-t border-border">
                {{ $users->withQueryString()->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
