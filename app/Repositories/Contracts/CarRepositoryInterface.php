<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Car;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface CarRepositoryInterface
{
    public function paginate(?string $search = null, int $perPage = 15, ?int $regionId = null): LengthAwarePaginator;

    public function findById(int $id): ?Car;

    public function existsSince(string $plateNumber, int $regionId, CarbonInterface $since): bool;

    public function exists(string $plateNumber, int $regionId, CarbonInterface $detectedAt): bool;

    public function linkUnorderedToOrder(string $plateNumber, int $regionId, int $orderId): int;

    public function getRecentUnordered(int $regionId, int $limit = 15): Collection;

    public function create(array $data): Car;

    public function update(int $id, array $data): bool;

    public function count(): int;
}
