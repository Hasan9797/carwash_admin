<x-app-layout :breadcrumbs="[
    ['label' => __('common.dashboard'), 'url' => route('dashboard')],
    ['label' => __('common.system_administration')],
    ['label' => __('common.users'), 'url' => route('users.index')],
    ['label' => __('users.new_user')],
]">

    @php
        $initialRole = (string) old('role', $roles[0]->value ?? '');
    @endphp

    <div class="mx-auto w-full max-w-5xl">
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
                class="grid grid-cols-1 gap-5 md:grid-cols-2"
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

                @if(auth()->user()->isOperator())
                    <div>
                        <label for="role" class="block text-xs font-medium text-content mb-1.5">{{ __('users.role') }}</label>
                        <div class="rounded-lg border border-border bg-surface-2 px-3.5 py-2.5 text-sm font-medium text-content">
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

                @if(auth()->user()->isAdmin())
                    <x-input
                        label="{{ __('users.chat_id') }}"
                        name="chat_id"
                        :value="old('chat_id')"
                        maxlength="64"
                        placeholder="{{ __('users.chat_id_placeholder') }}"
                    />
                @else
                    <x-input
                        label="{{ __('users.chat_id') }}"
                        name="chat_id"
                        :value="old('chat_id')"
                        disabled
                        placeholder="{{ __('users.chat_id_bot_managed') }}"
                    />
                @endif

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

                <div x-bind:class="canLogin ? '' : 'md:col-span-2'">
                    @if(auth()->user()->isOperator())
                        <label for="region_id" class="block text-xs font-medium text-content mb-1.5">{{ __('users.branch') }}</label>
                        <div class="rounded-lg border border-border bg-surface-2 px-3.5 py-2.5 text-sm font-medium text-content">
                            {{ auth()->user()->region?->name ?? __('users.unassigned_branch') }}
                        </div>
                        <input type="hidden" name="region_id" value="{{ auth()->user()->region_id }}">
                    @else
                        <x-select label="{{ __('users.branch') }}" name="region_id" x-bind:required="role !== '{{ \App\Enums\UserRole::ADMIN->value }}'">
                            <option value="">{{ __('users.unassigned_branch') }}</option>
                            @foreach($regions as $reg)
                                <option value="{{ $reg->id }}" {{ old('region_id') == $reg->id ? 'selected' : '' }}>
                                    {{ $reg->name }}
                                </option>
                            @endforeach
                        </x-select>
                    @endif
                </div>

                <div x-show="canLogin" class="md:col-span-2" @if(! in_array($initialRole, [(string) \App\Enums\UserRole::ADMIN->value, (string) \App\Enums\UserRole::OPERATOR->value], true)) style="display: none;" @endif>
                    <x-input
                        label="{{ __('users.password_login_hint') }}"
                        name="password"
                        type="password"
                        x-bind:disabled="!canLogin"
                        placeholder="{{ __('users.password_min_hint') }}"
                    />
                </div>

                <div class="md:col-span-2 grid grid-cols-1 gap-3 {{ auth()->user()->isAdmin() ? 'sm:grid-cols-2' : '' }}">
                    @if(auth()->user()->isAdmin())
                        <label for="telegram_allowed" class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-surface-2 px-4 py-3">
                            <input type="hidden" name="telegram_allowed" value="0">
                            <input type="checkbox" name="telegram_allowed" id="telegram_allowed" value="1" {{ old('telegram_allowed') ? 'checked' : '' }} class="h-5 w-5 rounded border-border bg-surface text-primary focus:ring-primary/20">
                            <span class="text-sm font-medium text-content">{{ __('users.telegram_access') }}</span>
                        </label>
                    @endif
                    <label for="is_active" class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-surface-2 px-4 py-3">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="h-5 w-5 rounded border-border bg-surface text-primary focus:ring-primary/20">
                        <span class="text-sm font-medium text-content">{{ __('users.is_active') }}</span>
                    </label>
                </div>

                <div class="md:col-span-2 flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
                    <a href="{{ route('users.index') }}"><x-button variant="secondary">{{ __('common.cancel') }}</x-button></a>
                    <x-button type="submit" variant="primary">{{ __('common.save') }}</x-button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>
