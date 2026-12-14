<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Kameradan kelib, hali `cars` jadvaliga yozilmagan mashinalar (Redis).
 *
 * O'zgartiruvchi chaqiriqlar `withLock()` ichida bajarilishi shart.
 *
 * @phpstan-type PendingCar array{plate_number: string, region_id: int, camera_id: ?string, detected_at: string}
 */
class PendingCarStore
{
    private const string KEY = 'pending_cars';

    private const string LOCK_KEY = 'pending_cars_lock';

    /**
     * Webhook, cron va zakaz yaratish bir-biriga xalaqit bermasligi uchun umumiy lock.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function withLock(Closure $callback): mixed
    {
        return $this->store()->getStore()->lock(self::LOCK_KEY, 30)->block(5, $callback);
    }

    /**
     * @return array<int, PendingCar>
     */
    public function all(): array
    {
        return $this->store()->get(self::KEY, []);
    }

    /**
     * @param  PendingCar  $car
     */
    public function push(array $car): void
    {
        $this->replace([...$this->all(), $car]);
    }

    /**
     * @param  array<int, PendingCar>  $cars
     */
    public function replace(array $cars): void
    {
        if ($cars === []) {
            $this->store()->forget(self::KEY);

            return;
        }

        $this->store()->forever(self::KEY, array_values($cars));
    }

    private function store(): Repository
    {
        return Cache::store('camera');
    }
}
