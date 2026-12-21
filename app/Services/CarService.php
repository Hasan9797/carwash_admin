<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\CarWebhookDTO;
use App\Models\Car;
use App\Models\Order;
use App\Models\Region;
use App\Repositories\Contracts\CarRepositoryInterface;
use App\Services\Telegram\TelegramCarNotificationService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class CarService
{
    public function __construct(
        protected CarRepositoryInterface $carRepository,
        protected PendingCarStore $pendingCars,
        protected TelegramCarNotificationService $telegramNotifications,
    ) {}

    /**
     * Kameradan kelgan raqamni Redis ga yozadi. `cars` ga faqat zakaz yaratilganda tushadi.
     *
     * @return array{plate_number: string, detected_at: Carbon, created: bool}
     */
    public function registerFromCamera(CarWebhookDTO $dto, int $regionId): array
    {
        $plate = Car::normalizePlateNumber($dto->plateNumber);
        $detectedAt = Carbon::instance($dto->detectedAt ?? Carbon::now())
            ->setTimezone((string) config('app.timezone'));

        $created = $this->pendingCars->remember($plate, $regionId, $dto->cameraId, $detectedAt);

        // Kamera xabarnomasi o'chirilgan: adminlarga endi zakaz yaratilganda xabar boradi (OrderService::create).
        // if ($created) {
        //     dispatch(fn () => rescue(fn () => $this->telegramNotifications->notifyCarEntered(
        //         $plate, $regionId, $dto->cameraId, $detectedAt
        //     )))->afterResponse();
        // }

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
     * Zakaz uchun mashina yozuvini yaratadi. Redis ishlamasa ham zakaz saqlanishi kerak.
     */
    public function createForOrder(Order $order): void
    {
        $seen = rescue(fn (): ?array => $this->pendingCars->find($order->plate_number, $order->region_id));

        $this->carRepository->create([
            'plate_number' => $order->plate_number,
            'region_id' => $order->region_id,
            'order_id' => $order->id,
            'camera_id' => $seen['camera_id'] ?? null,
            'detected_at' => $seen
                ? Carbon::parse($seen['first_seen'])->setTimezone((string) config('app.timezone'))
                : Carbon::now(),
        ]);
    }

    public function markOrdered(string $plate, int $regionId): void
    {
        rescue(fn () => $this->pendingCars->markOrdered($plate, $regionId));
    }

    /**
     * Zakaz formasi uchun: kameradan o'tgan, hali zakaz qilinmagan mashinalar.
     *
     * @return list<array{plate_number: string, camera_id: string, time: string}>
     */
    public function getPending(int $regionId): array
    {
        $cars = collect(rescue(fn (): array => $this->pendingCars->all($regionId), []));

        // Zakaz uzoq boshlanmay qolsa, kamera raqamni qayta qo'shishi mumkin
        $active = Order::query()
            ->blocking()
            ->whereIn('plate_number', $cars->pluck('plate_number'))
            ->pluck('plate_number');

        return $cars
            ->reject(fn (array $car): bool => $active->contains($car['plate_number']))
            ->map(fn (array $car): array => [
                'plate_number' => $car['plate_number'],
                'camera_id' => $car['camera_id'] ?? 'Kamera',
                'time' => Carbon::parse($car['last_seen'])->setTimezone((string) config('app.timezone'))->format('H:i'),
            ])
            ->values()
            ->all();
    }

    /**
     * Mashinalar sahifasi uchun Redis dagi kutayotganlar. `$regionId` null bo'lsa, barcha regionlar.
     *
     * @return list<array{plate_number: string, camera_id: string, time: string}>
     */
    public function getPendingForList(?int $regionId, ?string $search = null): array
    {
        $regionIds = $regionId !== null ? collect([$regionId]) : Region::query()->pluck('id');
        $needle = Car::normalizePlateNumber((string) $search);

        return $regionIds
            ->flatMap(fn (int $id): array => $this->getPending($id))
            ->filter(fn (array $car): bool => str_contains($car['plate_number'], $needle))
            ->sortByDesc('time')
            ->values()
            ->all();
    }

    public function paginate(?string $search = null, int $perPage = 15, ?int $regionId = null, bool $todayOnly = false): LengthAwarePaginator
    {
        return $this->carRepository->paginate($search, $perPage, $regionId, $todayOnly);
    }

    public function getById(int $id): ?Car
    {
        return $this->carRepository->findById($id);
    }
}
