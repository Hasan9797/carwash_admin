<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\ReportFilterDTO;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Support\Collection;

class ReportService
{
    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
    ) {}

    public function getByCategory(ReportFilterDTO $filter): Collection
    {
        return $this->orderRepository->reportByCategory($filter);
    }

    public function getByRegion(ReportFilterDTO $filter): Collection
    {
        return $this->orderRepository->reportByRegion($filter);
    }

    public function getByOperator(ReportFilterDTO $filter): Collection
    {
        return $this->orderRepository->reportByOperator($filter);
    }

    public function getByWasher(ReportFilterDTO $filter): Collection
    {
        return $this->orderRepository->reportByWasher($filter);
    }

    /**
     * @return array{washer_share_percent: int, washers_share: float, owner_profit: float}
     */
    public function calculateRevenueSplit(float|int $totalAmount): array
    {
        $total = (float) $totalAmount;
        $percent = (int) config('carwash.washer_share_percent', 50);
        $washersShare = (float) round($total * $percent / 100);
        $ownerProfit = (float) round($total - $washersShare);

        return [
            'washer_share_percent' => $percent,
            'washers_share' => $washersShare,
            'owner_profit' => $ownerProfit,
        ];
    }
}
