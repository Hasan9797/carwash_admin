<x-app-layout :breadcrumbs="[
    ['label' => __('common.dashboard'), 'url' => route('dashboard')],
    ['label' => __('common.system_administration')],
    ['label' => __('common.users'), 'url' => route('users.index')],
    ['label' => __('users.new_user')],
]">

    @php
        $initialRole = (string) old('role', $roles[0]->value ?? '');
    @endphp

    <div class="max-w-2xl mx-auto">
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h2 class="text-xl font-bold text-content">{{ __('users.create_title') }}</h2>
                <p class="text-xs text-muted">{{ __('users.create_subtitle') }}</p>
            </div>
            <a href="{{ route('users.index') }}">
                <x-button variant="secondary" size="sm">{{ __('common.back') }}</x-button>
            </a>
        </div>

        <x-card>
            <form
                method="POST"
                action="{{ route('users.store') }}"
                class="space-y-5"
                x-data="{
                    role: @js($initialRole),
                    get canLogin() {
                        return this.role === '{{ \App\Enums\UserRole::ADMIN->value }}'
                            || this.role === '{{ \App\Enums\UserRole::OPERATOR->value }}';
                    }
                }"
            >
                @csrf

                <x-input label="{{ __('users.full_name') }}" name="name" required placeholder="{{ __('users.full_name_placeholder') }}" />

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @if(auth()->user()->isOperator())
                        <div>
                            <label class="block text-xs font-medium text-muted mb-1.5">{{ __('users.role') }}</label>
                            <div class="bg-surface-2 border border-border rounded-lg px-3.5 py-2 text-sm text-content font-medium">
                                {{ \App\Enums\UserRole::WASHER->label() }}
                            </div>
                            <input type="hidden" name="role" value="{{ \App\Enums\UserRole::WASHER->value }}">
                        </div>
                    @else
                        <x-select label="{{ __('users.role') }}" name="role" x-model="role" required>
                            @foreach($roles as $role)
                                <option value="{{ $role->value }}" {{ $initialRole === (string) $role->value ? 'selected' : '' }}>
                                    {{ $role->label() }}
                                </option>
                            @endforeach
                        </x-select>
                    @endif

                    <x-input label="{{ __('users.phone') }}" name="phone" placeholder="{{ __('users.phone_placeholder') }}" />
                </div>

                <div x-show="canLogin" @if(! in_array($initialRole, [(string) \App\Enums\UserRole::ADMIN->value, (string) \App\Enums\UserRole::OPERATOR->value], true)) style="display: none;" @endif>
                    <x-input
                        label="{{ __('users.email') }}"
                        name="email"
                        type="text"
                        x-bind:required="canLogin"
                        x-bind:disabled="!canLogin"
                        placeholder="{{ __('users.email_placeholder') }}"
                    />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @if(auth()->user()->isOperator())
                        <div>
                            <label class="block text-xs font-medium text-muted mb-1.5">{{ __('users.branch') }}</label>
                            <div class="bg-surface-2 border border-border rounded-lg px-3.5 py-2 text-sm text-content font-medium">
                                {{ auth()->user()->region?->name ?? __('users.unassigned_branch') }}
                            </div>
                            <input type="hidden" name="region_id" value="{{ auth()->user()->region_id }}">
                        </div>
                    @else
                        <x-select label="{{ __('users.branch') }}" name="region_id">
                            <option value="">{{ __('users.unassigned_branch') }}</option>
                            @foreach($regions as $reg)
                                <option value="{{ $reg->id }}" {{ old('region_id') == $reg->id ? 'selected' : '' }}>
                                    {{ $reg->name }}
                                </option>
                            @endforeach
                        </x-select>
                    @endif

                    <x-input label="Telegram Chat ID" name="chat_id" placeholder="123456789 (ixtiyoriy)" />
                </div>

                <div x-show="canLogin" @if(! in_array($initialRole, [(string) \App\Enums\UserRole::ADMIN->value, (string) \App\Enums\UserRole::OPERATOR->value], true)) style="display: none;" @endif>
                    <x-input
                        label="{{ __('users.password_login_hint') }}"
                        name="password"
                        type="password"
                        x-bind:disabled="!canLogin"
                        placeholder="{{ __('users.password_min_hint') }}"
                    />
                </div>

                <div class="flex items-center gap-2 pt-2">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="rounded border-border text-primary focus:ring-primary/20 bg-surface">
                    <label for="is_active" class="text-xs font-medium text-content">{{ __('users.is_active') }}</label>
                </div>

                <div class="pt-4 border-t border-border flex justify-end gap-3">
                    <a href="{{ route('users.index') }}"><x-button variant="secondary">{{ __('common.cancel') }}</x-button></a>
                    <x-button type="submit" variant="primary">{{ __('common.save') }}</x-button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>
