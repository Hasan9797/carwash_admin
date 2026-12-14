<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\OrderStatus;
use App\Models\Car;
use App\Repositories\Contracts\CarRepositoryInterface;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class CarRepository implements CarRepositoryInterface
{
    public function paginate(?string $search = null, int $perPage = 15, ?int $regionId = null): LengthAwarePaginator
    {
        return Car::query()
            ->with('order')
            ->when(! empty($search), function ($q) use ($search) {
                $normalized = Car::normalizePlateNumber($search);
                $q->whereLike('plate_number', "%{$normalized}%");
            })
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->orderBy('detected_at', 'desc')
            ->paginate($perPage);
    }

    public function findById(int $id): ?Car
    {
        return Car::query()->with(['order.category', 'order.operator', 'order.washer'])->find($id);
    }

    public function existsSince(string $plateNumber, int $regionId, CarbonInterface $since): bool
    {
        return Car::query()
            ->where('plate_number', $plateNumber)
            ->where('region_id', $regionId)
            ->where('detected_at', '>=', $since)
            ->exists();
    }

    public function exists(string $plateNumber, int $regionId, CarbonInterface $detectedAt): bool
    {
        return Car::query()
            ->where('plate_number', $plateNumber)
            ->where('region_id', $regionId)
            ->where('detected_at', $detectedAt)
            ->exists();
    }

    public function linkUnorderedToOrder(string $plateNumber, int $regionId, int $orderId): int
    {
        return Car::query()
            ->where('plate_number', $plateNumber)
            ->where('region_id', $regionId)
            ->whereNull('order_id')
            ->where('detected_at', '>=', Carbon::now()->subHours(24))
            ->update(['order_id' => $orderId]);
    }

    public function getRecentUnordered(int $regionId, int $limit = 15): Collection
    {
        // Oxirgi 24 soatda kelgan, hali zakazga ulanmagan va faol zakazi bo'lmagan mashinalar
        return Car::query()
            ->where('region_id', $regionId)
            ->whereNull('order_id')
            ->whereNotIn('plate_number', function ($sub) {
                $sub->select('plate_number')
                    ->from('orders')
                    ->whereIn('status', [OrderStatus::NEW->value, OrderStatus::IN_PROGRESS->value]);
            })
            ->where('detected_at', '>=', Carbon::now()->subHours(24))
            ->orderBy('detected_at', 'desc')
            ->get()
            ->unique('plate_number')
            ->take($limit)
            ->values();
    }

    public function create(array $data): Car
    {
        return Car::create($data);
    }

    public function update(int $id, array $data): bool
    {
        $car = Car::query()->find($id);

        return $car ? $car->update($data) : false;
    }

    public function count(): int
    {
        return Car::query()->count();
    }
}
