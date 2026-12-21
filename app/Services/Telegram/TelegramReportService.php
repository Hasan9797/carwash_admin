<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Region;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TelegramReportService
{
    public function __construct(protected ReportService $reportService) {}

    /**
     * Filial va kategoriya kesimida Telegram hisobot bloklarini tuzadi.
     *
     * @return array<int, string>
     */
    public function buildReportBlocks(Carbon $from, Carbon $to, ?int $regionId = null): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $start = $from->copy()->timezone($timezone)->startOfDay();
        $end = $to->copy()->timezone($timezone)->endOfDay();

        $dateRange = $start->toDateString() === $end->toDateString()
            ? $start->format('d.m.Y')
            : $start->format('d.m.Y').' – '.$end->format('d.m.Y');

        $rows = DB::table('orders')
            ->join('regions', 'orders.region_id', '=', 'regions.id')
            ->join('categories', 'orders.category_id', '=', 'categories.id')
            ->select([
                'orders.region_id',
                'regions.name_uz as region_name',
                'orders.category_id',
                'categories.name_uz as category_name',
                DB::raw('COUNT(*) as total_count'),
                DB::raw('COALESCE(SUM(orders.price), 0) as amount'),
            ])
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($regionId !== null, fn ($q) => $q->where('orders.region_id', $regionId))
            ->groupBy('orders.region_id', 'regions.name_uz', 'orders.category_id', 'categories.name_uz')
            ->orderBy('regions.name_uz')
            ->orderByDesc('total_count')
            ->get();

        if ($rows->isEmpty()) {
            if ($regionId !== null) {
                $region = Region::query()->find($regionId);
                $regionName = e($region?->getTranslation('name', 'uz') ?: 'Filial');

                return [
                    "📊 <b>KUNLIK HISOBOT — {$regionName}</b>\n"
                    ."📅 <i>{$dateRange}</i>\n"
                    ."━━━━━━━━━━━━━━━━━━━━\n\n"
                    ."ℹ️ Tanlangan davr uchun ma'lumot topilmadi.",
                ];
            }

            return [
                "📊 <b>KUNLIK HISOBOT — Barcha filiallar</b>\n"
                ."📅 <i>{$dateRange}</i>\n"
                ."━━━━━━━━━━━━━━━━━━━━\n\n"
                ."ℹ️ Tanlangan davr uchun ma'lumot topilmadi.",
            ];
        }

        $groupedByRegion = $rows->groupBy('region_id');
        $blocks = [];

        foreach ($groupedByRegion as $regionRows) {
            $regionName = e((string) ($regionRows->first()->region_name ?? 'Filial'));
            $regionAmount = (float) $regionRows->sum('amount');

            $lines = [
                "📊 <b>KUNLIK HISOBOT — {$regionName}</b>",
                "📅 <i>{$dateRange}</i>",
                '━━━━━━━━━━━━━━━━━━━━',
                '',
            ];

            foreach ($regionRows as $row) {
                $categoryName = e((string) ($row->category_name ?? '—'));
                $total = (int) $row->total_count;

                $lines[] = "🚗 <b>{$categoryName}</b> — <b>{$total} ta</b>";
            }

            $lines[] = '';

            $lines[] = '━━━━━━━━━━━━━━━━━━━━';
            $revenueSplit = $this->reportService->calculateRevenueSplit($regionAmount);
            $formattedAmount = format_money($regionAmount, false);
            $formattedWashersShare = format_money($revenueSplit['washers_share'], false);
            $formattedOwnerProfit = format_money($revenueSplit['owner_profit'], false);
            $washerSharePercent = $revenueSplit['washer_share_percent'];
            $ownerSharePercent = 100 - $washerSharePercent;
            $lines[] = "💰 <b>Jami tushum:</b> <code>{$formattedAmount} so'm</code>";
            $lines[] = "👷 <b>Hodimlar ulushi ({$washerSharePercent}%):</b> <code>{$formattedWashersShare} so'm</code>";
            $lines[] = "📈 <b>Qolgan foyda ({$ownerSharePercent}%):</b> <code>{$formattedOwnerProfit} so'm</code>";

            $blocks[] = implode("\n", $lines);
        }

        return $blocks;
    }
}
