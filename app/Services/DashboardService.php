<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class DashboardService
{
    public const string CACHE_KEY_STATS = 'dashboard_stats';

    public const string CACHE_KEY_CHART = 'dashboard_chart_weekly';

    public const int CACHE_TTL_SECONDS = 300; // 5 daqiqa

    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
        protected UserRepositoryInterface $userRepository,
        protected ReportService $reportService,
    ) {}

    /**
     * @return array{
     *     operators_count: int,
     *     washers_count: int,
     *     total_orders_count: int,
     *     done_orders_count: int,
     *     today_washed_count: int,
     *     total_amount_done: float,
     *     washer_share_percent: int,
     *     washers_share: float,
     *     owner_profit: float
     * }
     */
    public function getStatistics(?int $regionId = null): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $todayDate = Carbon::today($timezone)->toDateString();
        $key = $this->cacheKey(self::CACHE_KEY_STATS, $regionId);
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['stats_date'] ?? null) !== $todayDate) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::CACHE_TTL_SECONDS, function () use ($todayDate, $regionId): array {
            $totalAmountDone = $this->orderRepository->totalAmountDone($regionId);
            $split = $this->reportService->calculateRevenueSplit($totalAmountDone);

            return [
                'stats_date' => $todayDate,
                'operators_count' => $this->userRepository->countByRole(UserRole::OPERATOR, $regionId),
                'washers_count' => $this->userRepository->countByRole(UserRole::WASHER, $regionId),
                'total_orders_count' => $this->orderRepository->countAll($regionId),
                'done_orders_count' => $this->orderRepository->countDone($regionId),
                'today_washed_count' => $this->orderRepository->countTodayWashed($regionId),
                'total_amount_done' => $totalAmountDone,
                'washer_share_percent' => $split['washer_share_percent'],
                'washers_share' => $split['washers_share'],
                'owner_profit' => $split['owner_profit'],
            ];
        });
    }

    /**
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    public function getWeeklyChartData(?int $regionId = null): array
    {
        $key = $this->cacheKey(self::CACHE_KEY_CHART, $regionId);

        return Cache::remember($key, self::CACHE_TTL_SECONDS, function () use ($regionId): array {
            return $this->orderRepository->getWeeklyCompletedOrders($regionId);
        });
    }

    /**
     * Umumiy (admin) kesh va berilgan filial keshini tozalaydi.
     */
    public function clearCache(?int $regionId = null): void
    {
        foreach (array_unique([null, $regionId], SORT_REGULAR) as $id) {
            Cache::forget($this->cacheKey(self::CACHE_KEY_STATS, $id));
            Cache::forget($this->cacheKey(self::CACHE_KEY_CHART, $id));
        }
    }

    private function cacheKey(string $key, ?int $regionId): string
    {
        return $regionId === null ? $key : "{$key}:{$regionId}";
    }
}
