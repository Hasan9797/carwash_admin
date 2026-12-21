<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\DTO\OrderFilterDTO;
use App\DTO\ReportFilterDTO;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderRepository implements OrderRepositoryInterface
{
    public function paginate(OrderFilterDTO $filter): LengthAwarePaginator
    {
        return Order::query()
            ->with(['category', 'operator', 'washer', 'region'])
            ->when(! empty($filter->search), function ($q) use ($filter) {
                $term = trim((string) $filter->search);
                $q->whereLike('plate_number', "%{$term}%");
            })
            ->when(! empty($filter->dateFrom), fn ($q) => $q->whereDate('created_at', '>=', $filter->dateFrom))
            ->when(! empty($filter->dateTo), fn ($q) => $q->whereDate('created_at', '<=', $filter->dateTo))
            ->when(! empty($filter->categoryId), fn ($q) => $q->where('category_id', $filter->categoryId))
            ->when(! empty($filter->washerId), fn ($q) => $q->where('washer_id', $filter->washerId))
            ->when(! empty($filter->regionId), fn ($q) => $q->where('region_id', $filter->regionId))
            ->when($filter->forceEmpty, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('id', 'desc')
            ->paginate($filter->perPage);
    }

    public function findById(int $id): ?Order
    {
        return Order::query()
            ->with(['category', 'operator', 'washer', 'region'])
            ->find($id);
    }

    public function create(array $data): Order
    {
        return Order::create($data);
    }

    public function countToday(?int $regionId = null): int
    {
        return Order::query()
            ->whereBetween('created_at', $this->todayBounds())
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->count();
    }

    public function totalAmountToday(?int $regionId = null): float
    {
        return (float) Order::query()
            ->whereBetween('created_at', $this->todayBounds())
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->sum('price');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function todayBounds(): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $today = Carbon::today($timezone);

        return [$today->copy()->startOfDay(), $today->copy()->endOfDay()];
    }

    public function getWeeklyOrders(?int $regionId = null): array
    {
        $startDate = Carbon::today()->subDays(6)->startOfDay();
        $endDate = Carbon::today()->endOfDay();

        $records = Order::query()
            ->selectRaw('DATE(created_at) as wash_date, COUNT(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($regionId !== null, fn ($q) => $q->where('region_id', $regionId))
            ->groupBy('wash_date')
            ->pluck('count', 'wash_date')
            ->all();

        $labels = [];
        $values = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $dateString = $date->toDateString();
            $labels[] = $date->locale(carbon_locale())->isoFormat('DD MMM');
            $values[] = (int) ($records[$dateString] ?? 0);
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    public function reportByCategory(ReportFilterDTO $filter): Collection
    {
        $locale = app()->getLocale();
        $titleExpression = match ($locale) {
            'ru' => "COALESCE(NULLIF(categories.name_ru, ''), categories.name_uz)",
            'uz_Cyrl', 'crl' => "COALESCE(NULLIF(categories.name_crl, ''), categories.name_uz)",
            default => 'categories.name_uz',
        };

        $query = DB::table('orders')
            ->join('categories', 'orders.category_id', '=', 'categories.id')
            ->select([
                'categories.id',
                DB::raw("{$titleExpression} as title"),
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('COALESCE(SUM(orders.price), 0) as total_amount'),
                DB::raw('COALESCE(AVG(orders.price), 0) as average_amount'),
            ]);

        $this->applyReportFilters($query, $filter);

        return $query->groupBy('categories.id', 'categories.name_uz', 'categories.name_ru', 'categories.name_crl')
            ->orderByDesc('total_amount')
            ->get();
    }

    public function reportByRegion(ReportFilterDTO $filter): Collection
    {
        $locale = app()->getLocale();
        $titleExpression = match ($locale) {
            'ru' => "COALESCE(NULLIF(regions.name_ru, ''), regions.name_uz)",
            'uz_Cyrl', 'crl' => "COALESCE(NULLIF(regions.name_crl, ''), regions.name_uz)",
            default => 'regions.name_uz',
        };

        $query = DB::table('orders')
            ->join('regions', 'orders.region_id', '=', 'regions.id')
            ->select([
                'regions.id',
                DB::raw("{$titleExpression} as title"),
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('COALESCE(SUM(orders.price), 0) as total_amount'),
                DB::raw('COALESCE(AVG(orders.price), 0) as average_amount'),
            ]);

        $this->applyReportFilters($query, $filter);

        return $query->groupBy('regions.id', 'regions.name_uz', 'regions.name_ru', 'regions.name_crl')
            ->orderByDesc('total_amount')
            ->get();
    }

    public function reportByOperator(ReportFilterDTO $filter): Collection
    {
        $locale = app()->getLocale();
        $regionNameExpression = match ($locale) {
            'ru' => "COALESCE(NULLIF(regions.name_ru, ''), regions.name_uz)",
            'uz_Cyrl', 'crl' => "COALESCE(NULLIF(regions.name_crl, ''), regions.name_uz)",
            default => 'regions.name_uz',
        };

        $query = DB::table('orders')
            ->join('users', 'orders.operator_id', '=', 'users.id')
            ->leftJoin('regions', 'orders.region_id', '=', 'regions.id')
            ->select([
                'users.id',
                'users.name as title',
                DB::raw("{$regionNameExpression} as region_name"),
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('COALESCE(SUM(orders.price), 0) as total_amount'),
                DB::raw('COALESCE(AVG(orders.price), 0) as average_amount'),
            ]);

        $this->applyReportFilters($query, $filter);

        return $query->groupBy('users.id', 'users.name', 'regions.id', 'regions.name_uz', 'regions.name_ru', 'regions.name_crl')
            ->orderByDesc('total_amount')
            ->get();
    }

    public function reportByWasher(ReportFilterDTO $filter): Collection
    {
        $locale = app()->getLocale();
        $regionNameExpression = match ($locale) {
            'ru' => "COALESCE(NULLIF(regions.name_ru, ''), regions.name_uz)",
            'uz_Cyrl', 'crl' => "COALESCE(NULLIF(regions.name_crl, ''), regions.name_uz)",
            default => 'regions.name_uz',
        };

        $query = DB::table('orders')
            ->leftJoin('users', 'orders.washer_id', '=', 'users.id')
            ->leftJoin('regions', 'orders.region_id', '=', 'regions.id')
            ->select([
                DB::raw('COALESCE(users.id, 0) as id'),
                DB::raw("COALESCE(users.name, orders.washer_name, '—') as title"),
                DB::raw("{$regionNameExpression} as region_name"),
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('COALESCE(SUM(orders.price), 0) as total_amount'),
                DB::raw('COALESCE(AVG(orders.price), 0) as average_amount'),
            ]);

        $this->applyReportFilters($query, $filter);

        return $query->groupBy('users.id', 'users.name', 'orders.washer_name', 'regions.id', 'regions.name_uz', 'regions.name_ru', 'regions.name_crl')
            ->orderByDesc('total_amount')
            ->get();
    }

    protected function decodeTranslatable(?string $value): string
    {
        if (! $value) {
            return '';
        }

        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            $locale = app()->getLocale();

            return (string) (! empty($decoded[$locale]) ? $decoded[$locale] : ($decoded['uz'] ?? ''));
        }

        return $value;
    }

    private function applyReportFilters($query, ReportFilterDTO $filter): void
    {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');

        if (! empty($filter->dateFrom)) {
            $from = Carbon::parse($filter->dateFrom, $timezone);
            if (! str_contains($filter->dateFrom, ':')) {
                $from = $from->startOfDay();
            }
            $query->where('orders.created_at', '>=', $from);
        }
        if (! empty($filter->dateTo)) {
            $to = Carbon::parse($filter->dateTo, $timezone);
            if (! str_contains($filter->dateTo, ':')) {
                $to = $to->endOfDay();
            }
            $query->where('orders.created_at', '<=', $to);
        }
        if ($filter->regionId !== null) {
            $query->where('orders.region_id', $filter->regionId);
        }
    }
}
