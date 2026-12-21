<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'plate_number',
        'category_id',
        'operator_id',
        'washer_id',
        'washer_name',
        'washer_phone',
        'region_id',
        'price',
    ];

    /**
     * Shu raqamga yangi zakaz ochishga to'sqinlik qiladigan zakazlar: yaqinda ochilganlar.
     * Ikki operator yoki ikki marta bosish bitta mashinani ikki marta yozib qo'ymasligi uchun.
     */
    public function scopeBlocking(Builder $query): void
    {
        $query->where('created_at', '>=', now()->subMinutes((int) config('services.camera.ordered_ttl_minutes')));
    }

    public function blockingMessage(): string
    {
        return __('orders.plate_recently_ordered', ['plate' => $this->plate_number, 'id' => $this->id]);
    }

    public function getWasherDisplayNameAttribute(): string
    {
        return $this->washer?->name ?? $this->washer_name ?? '—';
    }

    public function getWasherDisplayPhoneAttribute(): ?string
    {
        $phone = $this->washer?->phone ?? $this->washer_phone;

        return $phone === null ? null : format_phone($phone);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    protected function plateNumber(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value !== null ? Car::normalizePlateNumber($value) : null,
        );
    }

    protected function washerPhone(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => $value === null ? null : normalize_phone($value),
            set: fn (mixed $value): ?string => normalize_phone($value),
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function washer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'washer_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
