<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Services\UserService;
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
        $clearCache = static function (self $user): void {
            self::clearWashersCache();

            // Admin bo'lgan yoki admin bo'lib qolgan (roli o'zgargan) user uchun
            if ($user->isAdmin() || $user->getOriginal('role') === UserRole::ADMIN) {
                self::clearTelegramAllowedAdminsCache();
            }
        };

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
        return app(UserService::class)->getTelegramAdminChatIds();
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
