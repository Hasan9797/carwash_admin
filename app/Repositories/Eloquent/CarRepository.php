<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Car;
use App\Repositories\Contracts\CarRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CarRepository implements CarRepositoryInterface
{
    public function paginate(?string $search = null, int $perPage = 15, ?int $regionId = null, bool $todayOnly = false): LengthAwarePaginator
    {
        return Car::query()
            ->with('order')
            ->when(! empty($search), function ($q) use ($search) {
                $normalized = Car::normalizePlateNumber($search);
                $q->whereLike('plate_number', "%{$normalized}%");
            })
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->when($todayOnly, fn ($q) => $q->where('detected_at', '>=', today()))
            ->orderBy('detected_at', 'desc')
            ->paginate($perPage);
    }

    public function findById(int $id): ?Car
    {
        return Car::query()->with(['order.category', 'order.operator', 'order.washer'])->find($id);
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
