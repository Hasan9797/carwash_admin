<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;

class UserService
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
    ) {}

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->userRepository->paginate($filters, $perPage);
    }

    public function getById(int $id): ?User
    {
        return $this->userRepository->findById($id);
    }

    public function getActiveWashers(?int $regionId = null): Collection
    {
        return $this->userRepository->getActiveWashers($regionId);
    }

    public function getActiveOperators(?int $regionId = null): Collection
    {
        return $this->userRepository->getActiveOperators($regionId);
    }

    /**
     * Bildirishnoma olishi kerak bo'lgan adminlarning chat_id lari.
     *
     * @return array<int, string>
     */
    public function getTelegramAdminChatIds(): array
    {
        return $this->userRepository->getTelegramAdminChatIds();
    }

    public function create(array $data): User
    {
        $role = $this->resolveRole($data['role'] ?? null);
        $rawEmail = isset($data['email']) ? strtolower(trim((string) $data['email'])) : '';
        $email = $rawEmail !== '' ? $rawEmail : null;

        $payload = [
            'name' => trim((string) $data['name']),
            'email' => $email,
            'role' => $role,
            'phone' => $data['phone'] ?? null,
            'region_id' => ! empty($data['region_id']) ? (int) $data['region_id'] : null,
            'is_active' => array_key_exists('is_active', $data)
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : true,
        ];

        if (array_key_exists('chat_id', $data)) {
            $payload['chat_id'] = $data['chat_id'];
        }

        if ($role === UserRole::ADMIN && array_key_exists('telegram_allowed', $data)) {
            $payload['telegram_allowed'] = filter_var($data['telegram_allowed'], FILTER_VALIDATE_BOOLEAN);
        } elseif ($role !== UserRole::ADMIN) {
            $payload['telegram_allowed'] = false;
        }

        if (! empty($data['password'])) {
            $payload['password'] = Hash::make((string) $data['password']);
        } elseif ($payload['role'] === UserRole::WASHER) {
            $payload['password'] = Hash::make('password');
        }

        return $this->userRepository->create($payload);
    }

    public function update(int $id, array $data): bool
    {
        $role = $this->resolveRole($data['role'] ?? null);
        $rawEmail = isset($data['email']) ? strtolower(trim((string) $data['email'])) : '';
        $email = ($role === UserRole::WASHER && $rawEmail === '') || $rawEmail === ''
            ? null
            : $rawEmail;

        $payload = [
            'name' => trim((string) $data['name']),
            'email' => $email,
            'role' => $role,
            'phone' => $data['phone'] ?? null,
            'region_id' => ! empty($data['region_id']) ? (int) $data['region_id'] : null,
        ];

        if (array_key_exists('chat_id', $data)) {
            $payload['chat_id'] = $data['chat_id'];
        }

        if ($role === UserRole::ADMIN && array_key_exists('telegram_allowed', $data)) {
            $payload['telegram_allowed'] = filter_var($data['telegram_allowed'], FILTER_VALIDATE_BOOLEAN);
        } elseif ($role !== UserRole::ADMIN) {
            $payload['telegram_allowed'] = false;
        }

        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        if (! empty($data['password'])) {
            $payload['password'] = Hash::make((string) $data['password']);
        }

        return $this->userRepository->update($id, $payload);
    }

    public function delete(int $id): bool
    {
        return $this->userRepository->delete($id);
    }

    public function setTelegramAccess(int $id, bool $isAllowed): bool
    {
        $user = $this->userRepository->findById($id);
        if (! $user?->isAdmin()) {
            return false;
        }

        return $user->forceFill(['telegram_allowed' => $isAllowed])->save();
    }

    private function resolveRole(mixed $role): UserRole
    {
        if ($role instanceof UserRole) {
            return $role;
        }

        if (is_numeric($role)) {
            return UserRole::from((int) $role);
        }

        if (is_string($role)) {
            $enum = UserRole::fromName($role);
            if ($enum !== null) {
                return $enum;
            }
        }

        return UserRole::OPERATOR;
    }
}
