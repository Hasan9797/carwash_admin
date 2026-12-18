<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\UserRole;
use App\Models\Region;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class UserRepository implements UserRepositoryInterface
{
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return User::query()
            ->with('region')
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $search = trim((string) $filters['search']);
                $normalizedPhone = normalize_phone($search);
                $phoneDigits = preg_replace('/\D+/', '', $search);
                $phoneExpression = DB::connection()->getDriverName() === 'mysql'
                    ? 'CAST(phone AS CHAR)'
                    : 'CAST(phone AS TEXT)';

                $q->where(function ($sub) use ($search, $normalizedPhone, $phoneDigits, $phoneExpression) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('chat_id', 'like', "%{$search}%");

                    if ($normalizedPhone !== null) {
                        $sub->orWhere('phone', $normalizedPhone);
                    } elseif (is_string($phoneDigits) && $phoneDigits !== '') {
                        $sub->orWhereRaw("{$phoneExpression} LIKE ?", ["%{$phoneDigits}%"]);
                    }
                });
            })
            ->when(! empty($filters['exclude_admin']), fn ($q) => $q->where('role', '!=', UserRole::ADMIN->value))
            ->when(! empty($filters['force_empty']), fn ($q) => $q->whereRaw('1 = 0'))
            ->when(! empty($filters['role']), function ($q) use ($filters) {
                $raw = $filters['role'];
                if (is_numeric($raw)) {
                    $q->where('role', (int) $raw);
                } elseif ($raw instanceof UserRole) {
                    $q->where('role', $raw->value);
                } elseif (is_string($raw) && ($enum = UserRole::fromName($raw)) !== null) {
                    $q->where('role', $enum->value);
                }
            })
            ->when(! empty($filters['region_id']), fn ($q) => $q->where('region_id', $filters['region_id']))
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    public function findById(int $id): ?User
    {
        return User::query()->with('region')->find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    public function getActiveWashers(?int $regionId = null): Collection
    {
        $rows = Cache::remember(User::CACHE_KEY_ACTIVE_WASHERS, 3600, fn (): array => $this->fetchActiveWasherRows());

        if (! is_array($rows)) {
            Cache::forget(User::CACHE_KEY_ACTIVE_WASHERS);
            $rows = $this->fetchActiveWasherRows();
            Cache::put(User::CACHE_KEY_ACTIVE_WASHERS, $rows, 3600);
        }

        $washers = new Collection(array_map(function (array $row): User {
            $user = new User;
            $user->forceFill([
                'id' => $row['id'],
                'name' => $row['name'],
                'region_id' => $row['region_id'],
            ]);
            $user->exists = true;

            if (is_array($row['region'] ?? null)) {
                $region = new Region;
                $region->forceFill($row['region']);
                $region->exists = true;
                $user->setRelation('region', $region);
            }

            return $user;
        }, $rows));

        if ($regionId !== null) {
            return $washers->filter(
                fn (User $washer): bool => $washer->region_id !== null && (int) $washer->region_id === $regionId
            );
        }

        return $washers;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchActiveWasherRows(): array
    {
        return User::query()
            ->with('region')
            ->where('role', UserRole::WASHER->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'region_id' => $user->region_id,
                'region' => $user->region ? [
                    'id' => $user->region->id,
                    'name_uz' => $user->region->name_uz,
                    'name_ru' => $user->region->name_ru,
                    'name_crl' => $user->region->name_crl,
                ] : null,
            ])
            ->all();
    }

    public function getActiveOperators(?int $regionId = null): Collection
    {
        return User::query()
            ->where('role', UserRole::OPERATOR->value)
            ->where('is_active', true)
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->orderBy('name')
            ->get();
    }

    public function getTelegramAdminChatIds(): array
    {
        $cached = Cache::get(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS);

        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $chatIds = User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('is_active', true)
            ->where('telegram_allowed', true)
            ->whereNotNull('chat_id')
            ->where('chat_id', '!=', '')
            ->orderBy('id')
            ->pluck('chat_id')
            ->map(fn (string|int $chatId): string => (string) $chatId)
            ->all();

        if ($chatIds !== []) {
            Cache::put(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS, $chatIds, now()->addDay());
        }

        return $chatIds;
    }

    public function create(array $data): User
    {
        return User::create($data);
    }

    public function update(int $id, array $data): bool
    {
        $user = $this->findById($id);

        return $user ? $user->update($data) : false;
    }

    public function delete(int $id): bool
    {
        $user = $this->findById($id);

        return $user ? (bool) $user->delete() : false;
    }

    public function countByRole(UserRole $role, ?int $regionId = null): int
    {
        return User::query()
            ->where('role', $role->value)
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->count();
    }
}
