<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const string CACHE_KEY_ACTIVE_WASHERS = 'users_active_washers_v2';

    public const string CACHE_KEY_TELEGRAM_ALLOWED_ADMINS = 'users_telegram_allowed_admins_v1';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'chat_id',
        'region_id',
        'is_active',
        'telegram_allowed',
        'locale',
        'theme',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'telegram_allowed' => 'boolean',
        ];
    }

    protected function phone(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => $value === null ? null : normalize_phone($value),
            set: fn (mixed $value): ?string => normalize_phone($value),
        );
    }

    protected static function booted(): void
    {
        $clearCache = static function (): void {
            self::clearWashersCache();
            self::clearTelegramAllowedAdminsCache();
        };

        // Before hooks
        static::creating($clearCache);
        static::updating($clearCache);
        static::deleting($clearCache);

        // After hooks
        static::created($clearCache);
        static::updated($clearCache);
        static::deleted($clearCache);
    }

    public static function clearWashersCache(): void
    {
        Cache::forget(self::CACHE_KEY_ACTIVE_WASHERS);
    }

    /**
     * @return array<int, string>
     */
    public static function getTelegramAllowedAdminChatIds(): array
    {
        $cached = Cache::get(self::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS);

        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $chatIds = self::query()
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
            Cache::put(self::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS, $chatIds, now()->addDay());
        }

        return $chatIds;
    }

    public static function isTelegramAllowedAdminChat(string|int $chatId): bool
    {
        return in_array((string) $chatId, self::getTelegramAllowedAdminChatIds(), true);
    }

    public static function clearTelegramAllowedAdminsCache(): void
    {
        Cache::forget(self::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS);
    }

    /**
     * Foydalanuvchi ko'ra oladigan filial: null - hammasi (admin), 0 - hech qaysi.
     */
    public function scopedRegionId(): ?int
    {
        return $this->isOperator() ? (int) $this->region_id : null;
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function ordersAsOperator(): HasMany
    {
        return $this->hasMany(Order::class, 'operator_id');
    }

    public function ordersAsWasher(): HasMany
    {
        return $this->hasMany(Order::class, 'washer_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    public function isOperator(): bool
    {
        return $this->role === UserRole::OPERATOR;
    }

    public function isWasher(): bool
    {
        return $this->role === UserRole::WASHER;
    }
}
