<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\CarWebhookDTO;
use App\Models\Car;
use App\Models\Order;
use App\Repositories\Contracts\CarRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CarService
{
    public function __construct(
        protected CarRepositoryInterface $carRepository,
        protected PendingCarStore $pendingCars,
    ) {}

    /**
     * Kameradan kelgan raqamni Redis ga yozadi. DB ga `flushPending()` ko'chiradi.
     *
     * @return array{plate_number: string, detected_at: Carbon, created: bool}
     */
    public function registerFromCamera(CarWebhookDTO $dto, int $regionId): array
    {
        $plate = Car::normalizePlateNumber($dto->plateNumber);
        $detectedAt = Carbon::instance($dto->detectedAt ?? Carbon::now())
            ->setTimezone((string) config('app.timezone'));

        $created = $this->pendingCars->withLock(function () use ($dto, $plate, $regionId, $detectedAt): bool {
            $since = Carbon::now()->subMinutes((int) config('services.camera.dedupe_minutes', 2));

            $isPending = collect($this->pendingCars->all())->contains(
                fn (array $car): bool => $car['plate_number'] === $plate
                    && $car['region_id'] === $regionId
                    && Carbon::parse($car['detected_at'])->gte($since)
            );

            if ($isPending || $this->carRepository->existsSince($plate, $regionId, $since)) {
                return false;
            }

            $this->pendingCars->push([
                'plate_number' => $plate,
                'region_id' => $regionId,
                'camera_id' => $dto->cameraId,
                'detected_at' => $detectedAt->toIso8601String(),
            ]);

            return true;
        });

        Log::channel('camera')->info($created ? 'Camera car queued' : 'Camera duplicate skipped', [
            'plate_number' => $plate,
            'region_id' => $regionId,
        ]);

        return [
            'plate_number' => $plate,
            'detected_at' => $detectedAt,
            'created' => $created,
        ];
    }

    /**
     * Redis dagi mashinalarni `cars` jadvaliga ko'chiradi.
     */
    public function flushPending(): int
    {
        return $this->pendingCars->withLock(function (): int {
            $pending = $this->pendingCars->all();

            $written = DB::transaction(function () use ($pending): int {
                $written = 0;

                foreach ($pending as $car) {
                    $attributes = $this->toAttributes($car);

                    // Commit dan keyin Redis tozalanmay qolgan bo'lsa, qayta yozilmaydi
                    if ($this->carRepository->exists($attributes['plate_number'], $attributes['region_id'], $attributes['detected_at'])) {
                        continue;
                    }

                    $this->carRepository->create($attributes);
                    $written++;
                }

                return $written;
            });

            $this->pendingCars->replace([]);

            return $written;
        });
    }

    /**
     * Zakazni mashina yozuviga bog'laydi, yozuv bo'lmasa yaratadi.
     * PendingCarStore lock va DB transaction ichida chaqiriladi.
     */
    public function attachToOrder(Order $order): void
    {
        $linked = $this->carRepository->linkUnorderedToOrder($order->plate_number, $order->region_id, $order->id);

        if ($linked > 0) {
            return;
        }

        $pending = collect($this->pendingCars->all())
            ->filter(fn (array $car): bool => $car['plate_number'] === $order->plate_number && $car['region_id'] === $order->region_id)
            ->sortBy(fn (array $car): int => Carbon::parse($car['detected_at'])->getTimestamp())
            ->last();

        $attributes = $pending
            ? $this->toAttributes($pending)
            : ['plate_number' => $order->plate_number, 'region_id' => $order->region_id, 'detected_at' => Carbon::now()];

        $this->carRepository->create([...$attributes, 'order_id' => $order->id]);
    }

    /**
     * Zakaz saqlangandan keyin chaqiriladi (lock ichida).
     */
    public function forgetPending(string $plate, int $regionId): void
    {
        $this->pendingCars->replace(array_filter(
            $this->pendingCars->all(),
            fn (array $car): bool => $car['plate_number'] !== $plate || $car['region_id'] !== $regionId
        ));
    }

    public function paginate(?string $search = null, int $perPage = 15, ?int $regionId = null): LengthAwarePaginator
    {
        return $this->carRepository->paginate($search, $perPage, $regionId);
    }

    public function getById(int $id): ?Car
    {
        return $this->carRepository->findById($id);
    }

    public function getRecentUnordered(int $regionId, int $limit = 15): Collection
    {
        return $this->carRepository->getRecentUnordered($regionId, $limit);
    }

    /**
     * @param  array{plate_number: string, region_id: int, camera_id: ?string, detected_at: string}  $car
     * @return array{plate_number: string, region_id: int, camera_id: ?string, detected_at: Carbon}
     */
    private function toAttributes(array $car): array
    {
        return [
            'plate_number' => $car['plate_number'],
            'region_id' => $car['region_id'],
            'camera_id' => $car['camera_id'],
            'detected_at' => Carbon::parse($car['detected_at'])->setTimezone((string) config('app.timezone')),
        ];
    }
}
