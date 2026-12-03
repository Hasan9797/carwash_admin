<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $targetUserId = $this->route('user');

        if ($actor?->isOperator()) {
            if (! $actor->region_id) {
                return false;
            }

            if ($targetUserId) {
                $targetUser = User::find($targetUserId);
                if ($targetUser && (! $targetUser->isWasher() || $targetUser->region_id !== $actor->region_id)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('user') ? (int) $this->route('user') : null;
        $actor = $this->user();

        $roleRules = ['required', Rule::enum(UserRole::class)];
        if ($actor?->isOperator()) {
            $roleRules[] = Rule::in([UserRole::WASHER->value]);
        }

        $roleValue = (int) $this->input('role');
        $requiresLogin = in_array($roleValue, [UserRole::ADMIN->value, UserRole::OPERATOR->value], true);

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                $requiresLogin ? 'required' : 'nullable',
                'string',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'role' => $roleRules,
            'phone' => ['nullable', 'string', 'max:30'],
            'chat_id' => ['nullable', 'string', 'max:64', Rule::unique('users', 'chat_id')->ignore($userId)],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'password' => ['nullable', 'string', 'min:6'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'email' => __('users.email'),
        ];
    }
}
