<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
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

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'chat_id',
        'region_id',
        'is_active',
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
        ];
    }

    protected static function booted(): void
    {
        $clearCache = static function (): void {
            self::clearWashersCache();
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
