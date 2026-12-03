<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use Carbon\Carbon;

class TelegramCalendarService
{
    /**
     * @var array<int, string>
     */
    private const MONTH_NAMES = [
        1 => 'Yanvar',
        2 => 'Fevral',
        3 => 'Mart',
        4 => 'Aprel',
        5 => 'May',
        6 => 'Iyun',
        7 => 'Iyul',
        8 => 'Avgust',
        9 => 'Sentabr',
        10 => 'Oktabr',
        11 => 'Noyabr',
        12 => 'Dekabr',
    ];

    /**
     * @return array{text: string, reply_markup: array<string, mixed>}
     */
    public function buildCalendar(
        string $scope,
        int $regionId,
        int $year,
        int $month,
        ?string $startYmd = null,
        ?string $regionName = null,
    ): array {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $today = Carbon::today($timezone);
        $currentMonthStart = $today->copy()->startOfMonth();

        $viewMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone);
        if ($viewMonth->gt($currentMonthStart)) {
            $viewMonth = $currentMonthStart->copy();
        }

        $targetTitle = $scope === 'all' ? 'Barcha filiallar' : e($regionName ?: 'Filial');
        $startToken = ($startYmd && $startYmd !== '0') ? $startYmd : '0';

        if ($startToken !== '0') {
            $startDate = Carbon::createFromFormat('Ymd', $startToken, $timezone);
            $text = "📅 <b>{$targetTitle}</b>\n"
                ."Boshlanish sanasi: <b>{$startDate->format('d.m.Y')}</b>\n"
                .'2-qadam: <b>Tugash sanasini tanlang</b>';
        } else {
            $text = "📅 <b>{$targetTitle}</b>\n"
                .'1-qadam: <b>Boshlanish sanasini tanlang</b>';
        }

        $prevMonth = $viewMonth->copy()->subMonth();
        $nextMonth = $viewMonth->copy()->addMonth();
        $monthLabel = (self::MONTH_NAMES[$viewMonth->month] ?? '').' '.$viewMonth->year;

        $keyboard = [];

        // Oy navigatsiyasi
        $navRow = [
            [
                'text' => '◀️',
                'callback_data' => "rep:cal:nav:{$scope}:{$regionId}:{$prevMonth->format('Ym')}:{$startToken}",
            ],
            [
                'text' => $monthLabel,
                'callback_data' => 'rep:noop',
            ],
            $nextMonth->lte($currentMonthStart)
                ? [
                    'text' => '▶️',
                    'callback_data' => "rep:cal:nav:{$scope}:{$regionId}:{$nextMonth->format('Ym')}:{$startToken}",
                ]
                : [
                    'text' => ' ',
                    'callback_data' => 'rep:noop',
                ],
        ];
        $keyboard[] = $navRow;

        // Hafta kunlari sarlavhasi
        $weekdayRow = [];
        foreach (['Du', 'Se', 'Ch', 'Pa', 'Ju', 'Sh', 'Ya'] as $dayName) {
            $weekdayRow[] = [
                'text' => $dayName,
                'callback_data' => 'rep:noop',
            ];
        }
        $keyboard[] = $weekdayRow;

        // Kunlar kataklari
        $firstDayIso = $viewMonth->dayOfWeekIso; // 1..7
        $daysInMonth = $viewMonth->daysInMonth;
        $row = [];

        for ($i = 1; $i < $firstDayIso; $i++) {
            $row[] = ['text' => ' ', 'callback_data' => 'rep:noop'];
        }

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = $viewMonth->copy()->day($day);
            $ymd = $date->format('Ymd');

            if ($date->gt($today)) {
                $row[] = [
                    'text' => '·',
                    'callback_data' => 'rep:cal:future',
                ];
            } else {
                $label = ($startToken !== '0' && $ymd === $startToken) ? "📍{$day}" : (string) $day;
                $row[] = [
                    'text' => $label,
                    'callback_data' => "rep:cal:pick:{$scope}:{$regionId}:{$ymd}:{$startToken}",
                ];
            }

            if (count($row) === 7) {
                $keyboard[] = $row;
                $row = [];
            }
        }

        if ($row !== []) {
            while (count($row) < 7) {
                $row[] = ['text' => ' ', 'callback_data' => 'rep:noop'];
            }
            $keyboard[] = $row;
        }

        // Orqaga tugmasi
        $keyboard[] = [
            [
                'text' => '⬅️ Orqaga',
                'callback_data' => $scope === 'all' ? 'rep:scope:all' : "rep:reg:{$regionId}",
            ],
        ];

        return [
            'text' => $text,
            'reply_markup' => [
                'inline_keyboard' => $keyboard,
            ],
        ];
    }
}
