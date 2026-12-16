<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;

/**
 * Kameradan kelgan mashinalar (Redis, `camera` ulanishi).
 *
 * - `pending:{region}` — hash: hali zakaz qilinmagan raqamlar, yarim tunda o'chadi.
 * - `ordered:{region}:{plate}` — zakaz qilingan raqam, shu kalit turguncha kamera uni qayta qo'shmaydi.
 *
 * @phpstan-type PendingCar array{plate_number: string, camera_id: ?string, first_seen: string, last_seen: string}
 */
class PendingCarStore
{
    /**
     * @return bool Raqam ro'yxatga yangi qo'shildimi
     */
    public function remember(string $plate, int $regionId, ?string $cameraId, CarbonInterface $detectedAt): bool
    {
        if ($this->isOrdered($plate, $regionId)) {
            return false;
        }

        $key = $this->pendingKey($regionId);
        $seenAt = $detectedAt->toIso8601String();
        $car = ['camera_id' => $cameraId, 'first_seen' => $seenAt, 'last_seen' => $seenAt];

        $created = (bool) $this->redis()->hsetnx($key, $plate, json_encode($car));

        if (! $created && ($existing = $this->find($plate, $regionId)) !== null) {
            $car['first_seen'] = $existing['first_seen'];
            $this->redis()->hset($key, $plate, json_encode($car));
        }

        $this->redis()->expireat($key, Carbon::now()->addDay()->startOfDay()->getTimestamp());

        // Shu orada zakaz yaratilgan bo'lsa, raqam ro'yxatga qaytib qolmasligi kerak
        if ($this->isOrdered($plate, $regionId)) {
            $this->redis()->hdel($key, $plate);

            return false;
        }

        return $created;
    }

    /**
     * Oxirgi ko'rinish vaqti bo'yicha, eng yangisi birinchi.
     *
     * @return list<PendingCar>
     */
    public function all(int $regionId): array
    {
        $cars = [];

        foreach ($this->redis()->hgetall($this->pendingKey($regionId)) as $plate => $value) {
            $cars[] = ['plate_number' => (string) $plate, ...json_decode($value, true)];
        }

        usort($cars, fn (array $a, array $b): int => Carbon::parse($b['last_seen']) <=> Carbon::parse($a['last_seen']));

        return $cars;
    }

    /**
     * @return PendingCar|null
     */
    public function find(string $plate, int $regionId): ?array
    {
        $value = $this->redis()->hget($this->pendingKey($regionId), $plate);

        return is_string($value) ? ['plate_number' => $plate, ...json_decode($value, true)] : null;
    }

    public function markOrdered(string $plate, int $regionId): void
    {
        $seconds = (int) config('services.camera.ordered_ttl_minutes') * 60;

        // Avval belgi qo'yiladi, keyin ro'yxatdan o'chiriladi: tartib `remember()` uchun muhim
        $this->redis()->setex($this->orderedKey($plate, $regionId), $seconds, '1');
        $this->redis()->hdel($this->pendingKey($regionId), $plate);
    }

    private function isOrdered(string $plate, int $regionId): bool
    {
        return (bool) $this->redis()->exists($this->orderedKey($plate, $regionId));
    }

    private function pendingKey(int $regionId): string
    {
        return "pending:{$regionId}";
    }

    private function orderedKey(string $plate, int $regionId): string
    {
        return "ordered:{$regionId}:{$plate}";
    }

    private function redis(): Connection
    {
        return Redis::connection('camera');
    }
}
