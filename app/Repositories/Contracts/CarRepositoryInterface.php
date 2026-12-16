<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Car;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CarRepositoryInterface
{
    public function paginate(?string $search = null, int $perPage = 15, ?int $regionId = null, bool $todayOnly = false): LengthAwarePaginator;

    public function findById(int $id): ?Car;

    public function create(array $data): Car;

    public function update(int $id, array $data): bool;

    public function count(): int;
}
