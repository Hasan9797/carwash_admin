<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Repositories\Contracts\CarRepositoryInterface;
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
        protected CarRepositoryInterface $carRepository,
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
    public function getStatistics(): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $todayDate = Carbon::today($timezone)->toDateString();
        $cached = Cache::get(self::CACHE_KEY_STATS);

        if (is_array($cached) && ($cached['stats_date'] ?? null) !== $todayDate) {
            Cache::forget(self::CACHE_KEY_STATS);
        }

        return Cache::remember(self::CACHE_KEY_STATS, self::CACHE_TTL_SECONDS, function () use ($todayDate): array {
            $totalAmountDone = $this->orderRepository->totalAmountDone();
            $split = $this->reportService->calculateRevenueSplit($totalAmountDone);

            return [
                'stats_date' => $todayDate,
                'operators_count' => $this->userRepository->countByRole(UserRole::OPERATOR),
                'washers_count' => $this->userRepository->countByRole(UserRole::WASHER),
                'total_orders_count' => $this->orderRepository->countAll(),
                'done_orders_count' => $this->orderRepository->countDone(),
                'today_washed_count' => $this->orderRepository->countTodayWashed(),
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
    public function getWeeklyChartData(): array
    {
        return Cache::remember(self::CACHE_KEY_CHART, self::CACHE_TTL_SECONDS, function (): array {
            return $this->orderRepository->getWeeklyCompletedOrders();
        });
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_STATS);
        Cache::forget(self::CACHE_KEY_CHART);
    }
}
