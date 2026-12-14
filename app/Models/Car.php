<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Car extends Model
{
    use HasFactory;

    /** Davlat raqami faqat lotin harflari va raqamlardan iborat bo'ladi. */
    public const string PLATE_PATTERN = '/^[A-Z0-9]+$/';

    protected $fillable = [
        'plate_number',
        'region_id',
        'order_id',
        'camera_id',
        'detected_at',
    ];

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
        ];
    }

    protected function plateNumber(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value !== null ? self::normalizePlateNumber($value) : null,
        );
    }

    public static function normalizePlateNumber(string $plate): string
    {
        // Katta harf va bo'shliqlarsiz
        return mb_strtoupper((string) preg_replace('/\s+/u', '', trim($plate)));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
