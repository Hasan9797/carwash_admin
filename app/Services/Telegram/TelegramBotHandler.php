<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Region;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class TelegramBotHandler
{
    public function __construct(
        protected TelegramService $telegram,
        protected TelegramReportService $reportService,
        protected TelegramCalendarService $calendarService,
    ) {}

    public function handleUpdate(array $update): void
    {
        try {
            if (isset($update['callback_query'])) {
                $this->handleCallbackQuery($update['callback_query']);

                return;
            }

            if (isset($update['message'])) {
                $this->handleMessage($update['message']);

                return;
            }
        } catch (\Throwable $e) {
            Log::error('Telegram update processing error: '.$e->getMessage(), [
                'exception' => $e,
                'update' => $update,
            ]);
        }
    }

    protected function handleMessage(array $message): void
    {
        $chatId = $message['chat']['id'] ?? null;
        if (! $chatId) {
            return;
        }

        $text = trim((string) ($message['text'] ?? ''));
        $user = User::query()->where('chat_id', (string) $chatId)->first();

        if (! $user || ! $user->is_active) {
            $this->telegram->sendMessage(
                $chatId,
                "Sizga ruxsat berilmagan, admin bilan bog'laning",
                ['remove_keyboard' => true]
            );

            return;
        }

        if (! $user->isAdmin()) {
            $this->telegram->sendMessage(
                $chatId,
                'Bu bot faqat adminlar uchun',
                ['remove_keyboard' => true]
            );

            return;
        }

        if ($text === '/start') {
            $this->sendStartGreeting($user, $chatId);

            return;
        }

        $this->handleAdminCommand($chatId, $text);
    }

    protected function handleCallbackQuery(array $callbackQuery): void
    {
        $callbackId = (string) ($callbackQuery['id'] ?? '');
        $fromId = $callbackQuery['from']['id'] ?? null;
        $data = (string) ($callbackQuery['data'] ?? '');
        $message = $callbackQuery['message'] ?? null;
        $chatId = $message['chat']['id'] ?? $fromId;
        $messageId = isset($message['message_id']) ? (int) $message['message_id'] : null;

        $lookupChatId = $fromId ?? $chatId;
        $user = $lookupChatId ? User::query()->where('chat_id', (string) $lookupChatId)->first() : null;

        if (! $user || ! $user->is_active) {
            $this->telegram->answerCallbackQuery($callbackId, "Sizga ruxsat berilmagan, admin bilan bog'laning", true);

            return;
        }

        if (! $user->isAdmin()) {
            $this->telegram->answerCallbackQuery($callbackId, 'Bu bot faqat adminlar uchun', true);

            return;
        }

        if (str_starts_with($data, 'rep:')) {
            $this->handleAdminReportCallback($chatId, $messageId, $callbackId, $data);
        }
    }

    protected function sendStartGreeting(User $user, string|int $chatId): void
    {
        $name = e($user->name);

        $keyboard = [
            'keyboard' => [
                [['text' => '👥 Hodimlar'], ['text' => '🏢 Filiallar']],
                [['text' => '📊 Hisobotlar']],
            ],
            'resize_keyboard' => true,
        ];

        $text = "Assalomu alaykum, <b>{$name}</b>!\n"
            ."Kerakli bo'limni tanlang:";

        $this->telegram->sendMessage($chatId, $text, $keyboard);
    }

    protected function handleAdminCommand(string|int $chatId, string $text): void
    {
        if (in_array($text, ['👥 Hodimlar', 'Hodimlar'], true)) {
            $this->sendAdminUsersList($chatId);

            return;
        }

        if (in_array($text, ['🏢 Filiallar', 'Filiallar'], true)) {
            $this->sendAdminRegionsList($chatId);

            return;
        }

        if (in_array($text, ['📊 Hisobotlar', 'Hisobotlar'], true)) {
            $this->sendAdminReportScopeMenu($chatId);

            return;
        }

        $this->telegram->sendMessage(
            $chatId,
            'Iltimos, menyu tugmalaridan birini tanlang.'
        );
    }

    protected function sendAdminUsersList(string|int $chatId): void
    {
        $users = User::query()
            ->with('region')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        if ($users->isEmpty()) {
            $this->telegram->sendMessage($chatId, '👥 Hodimlar topilmadi.');

            return;
        }

        $lines = ["👥 <b>Hodimlar ({$users->count()} ta)</b>"];

        foreach ($users as $user) {
            $statusIcon = $user->is_active ? '✅' : '🚫';
            $name = e($user->name);
            $role = e($user->role->label('uz'));
            $region = e($user->region?->getTranslation('name', 'uz') ?: 'Biriktirilmagan');

            $lines[] = "{$statusIcon} <b>{$name}</b> — {$role} | {$region}";
        }

        $this->telegram->sendBlocks($chatId, $lines, "\n");
    }

    protected function sendAdminRegionsList(string|int $chatId): void
    {
        $regions = Region::query()
            ->orderBy('id')
            ->get();

        if ($regions->isEmpty()) {
            $this->telegram->sendMessage($chatId, '🏢 Filiallar topilmadi.');

            return;
        }

        $lines = ["🏢 <b>Filiallar ({$regions->count()} ta)</b>"];

        foreach ($regions as $region) {
            $statusIcon = $region->is_active ? '✅' : '🚫';
            $name = e($region->getTranslation('name', 'uz'));
            $lines[] = "{$statusIcon} <b>{$name}</b>";
        }

        $this->telegram->sendBlocks($chatId, $lines, "\n");
    }

    protected function sendAdminReportScopeMenu(string|int $chatId, ?int $editMessageId = null): void
    {
        $text = "📊 <b>Hisobotlar</b>\nYo'nalishni tanlang:";
        $markup = [
            'inline_keyboard' => [
                [
                    ['text' => "🏢 Filial bo'yicha", 'callback_data' => 'rep:scope:region'],
                    ['text' => '📊 Barchasi', 'callback_data' => 'rep:scope:all'],
                ],
            ],
        ];

        $this->sendOrEdit($chatId, $editMessageId, $text, $markup);
    }

    protected function handleAdminReportCallback(
        string|int $chatId,
        ?int $messageId,
        string $callbackId,
        string $data
    ): void {
        if ($data === 'rep:noop') {
            $this->telegram->answerCallbackQuery($callbackId);

            return;
        }

        if ($data === 'rep:cal:future') {
            $this->telegram->answerCallbackQuery($callbackId, "Kelajak sanasini tanlab bo'lmaydi", true);

            return;
        }

        if ($data === 'rep:scope:root') {
            $this->telegram->answerCallbackQuery($callbackId);
            $this->sendAdminReportScopeMenu($chatId, $messageId);

            return;
        }

        if ($data === 'rep:scope:all') {
            $this->telegram->answerCallbackQuery($callbackId);
            $this->sendPeriodMenu($chatId, $messageId, 'all', 0, '📊 <b>Barcha filiallar</b>');

            return;
        }

        if ($data === 'rep:scope:region') {
            $regions = Region::query()->orderBy('id')->get();
            if ($regions->isEmpty()) {
                $this->telegram->answerCallbackQuery($callbackId, 'Filiallar topilmadi', true);

                return;
            }

            $rows = [];
            $currentRow = [];
            foreach ($regions as $region) {
                $currentRow[] = [
                    'text' => $region->getTranslation('name', 'uz'),
                    'callback_data' => "rep:reg:{$region->id}",
                ];
                if (count($currentRow) === 2) {
                    $rows[] = $currentRow;
                    $currentRow = [];
                }
            }
            if ($currentRow !== []) {
                $rows[] = $currentRow;
            }
            $rows[] = [
                ['text' => '⬅️ Orqaga', 'callback_data' => 'rep:scope:root'],
            ];

            $this->telegram->answerCallbackQuery($callbackId);
            $this->sendOrEdit($chatId, $messageId, '🏢 <b>Filialni tanlang:</b>', ['inline_keyboard' => $rows]);

            return;
        }

        $parts = explode(':', $data);

        // rep:reg:{regionId}
        if (($parts[1] ?? '') === 'reg' && isset($parts[2])) {
            $regionId = (int) $parts[2];
            $region = Region::query()->find($regionId);
            if (! $region) {
                $this->telegram->answerCallbackQuery($callbackId, 'Filial topilmadi', true);

                return;
            }

            $this->telegram->answerCallbackQuery($callbackId);
            $regionTitle = '🏢 <b>'.e($region->getTranslation('name', 'uz')).'</b>';
            $this->sendPeriodMenu($chatId, $messageId, 'reg', $regionId, $regionTitle);

            return;
        }

        // rep:period:{scope}:{regionId}:{period}
        if (($parts[1] ?? '') === 'period' && count($parts) === 5) {
            [, , $scope, $regionIdRaw, $period] = $parts;
            $regionId = (int) $regionIdRaw;
            $timezone = (string) config('app.timezone', 'Asia/Tashkent');
            $today = Carbon::today($timezone);

            $from = match ($period) {
                'weekly' => $today->copy()->subDays(6)->startOfDay(),
                'monthly' => $today->copy()->subDays(29)->startOfDay(),
                default => $today->copy()->startOfDay(),
            };
            $to = $today->copy()->endOfDay();

            $targetRegionId = $scope === 'reg' ? $regionId : null;
            $blocks = $this->reportService->buildReportBlocks($from, $to, $targetRegionId);

            $this->telegram->answerCallbackQuery($callbackId);
            $this->telegram->sendBlocks($chatId, $blocks);

            return;
        }

        // rep:cal:open:{scope}:{regionId}:{ym}
        if (($parts[1] ?? '') === 'cal' && ($parts[2] ?? '') === 'open' && count($parts) === 6) {
            [, , , $scope, $regionIdRaw, $ym] = $parts;
            $this->renderCalendar($chatId, $messageId, $callbackId, $scope, (int) $regionIdRaw, $ym, null);

            return;
        }

        // rep:cal:nav:{scope}:{regionId}:{ym}:{startYmd}
        if (($parts[1] ?? '') === 'cal' && ($parts[2] ?? '') === 'nav' && count($parts) === 7) {
            [, , , $scope, $regionIdRaw, $ym, $startYmd] = $parts;
            $this->renderCalendar(
                $chatId,
                $messageId,
                $callbackId,
                $scope,
                (int) $regionIdRaw,
                $ym,
                $startYmd === '0' ? null : $startYmd
            );

            return;
        }

        // rep:cal:pick:{scope}:{regionId}:{pickedYmd}:{startYmd}
        if (($parts[1] ?? '') === 'cal' && ($parts[2] ?? '') === 'pick' && count($parts) === 7) {
            [, , , $scope, $regionIdRaw, $pickedYmd, $startYmd] = $parts;
            $regionId = (int) $regionIdRaw;

            $timezone = (string) config('app.timezone', 'Asia/Tashkent');
            $today = Carbon::today($timezone);
            $pickedDate = Carbon::createFromFormat('Ymd', $pickedYmd, $timezone);

            if (! $pickedDate) {
                $this->telegram->answerCallbackQuery($callbackId, "Noto'g'ri sana", true);

                return;
            }

            $pickedDate = $pickedDate->startOfDay();

            if ($pickedDate->gt($today)) {
                $this->telegram->answerCallbackQuery($callbackId, "Kelajak sanasini tanlab bo'lmaydi", true);

                return;
            }

            if ($startYmd === '0') {
                $this->renderCalendar(
                    $chatId,
                    $messageId,
                    $callbackId,
                    $scope,
                    $regionId,
                    $pickedDate->format('Ym'),
                    $pickedYmd
                );

                return;
            }

            $startDate = Carbon::createFromFormat('Ymd', $startYmd, $timezone);
            if (! $startDate) {
                $this->telegram->answerCallbackQuery($callbackId, "Noto'g'ri boshlanish sanasi", true);

                return;
            }
            $startDate = $startDate->startOfDay();

            if ($pickedDate->lt($startDate) || $startDate->diffInDays($pickedDate) > 30) {
                $this->telegram->answerCallbackQuery($callbackId, 'Davr 1 oydan oshmasligi kerak', true);

                return;
            }

            $this->telegram->answerCallbackQuery($callbackId);
            if ($messageId !== null) {
                $this->telegram->deleteMessage($chatId, $messageId);
            }

            $targetRegionId = $scope === 'reg' ? $regionId : null;
            $blocks = $this->reportService->buildReportBlocks(
                $startDate,
                $pickedDate->copy()->endOfDay(),
                $targetRegionId
            );

            $this->telegram->sendBlocks($chatId, $blocks);
        }
    }

    protected function sendPeriodMenu(
        string|int $chatId,
        ?int $editMessageId,
        string $scope,
        int $regionId,
        string $title
    ): void {
        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $currentYm = Carbon::today($timezone)->format('Ym');
        $backCallback = $scope === 'all' ? 'rep:scope:root' : 'rep:scope:region';

        $markup = [
            'inline_keyboard' => [
                [
                    ['text' => 'Kunlik', 'callback_data' => "rep:period:{$scope}:{$regionId}:daily"],
                    ['text' => 'Haftalik', 'callback_data' => "rep:period:{$scope}:{$regionId}:weekly"],
                ],
                [
                    ['text' => 'Oylik', 'callback_data' => "rep:period:{$scope}:{$regionId}:monthly"],
                    ['text' => '📅 Vaqt tanlash', 'callback_data' => "rep:cal:open:{$scope}:{$regionId}:{$currentYm}"],
                ],
                [
                    ['text' => '⬅️ Orqaga', 'callback_data' => $backCallback],
                ],
            ],
        ];

        $this->sendOrEdit($chatId, $editMessageId, "{$title}\nDavrni tanlang:", $markup);
    }

    protected function renderCalendar(
        string|int $chatId,
        ?int $messageId,
        string $callbackId,
        string $scope,
        int $regionId,
        string $ym,
        ?string $startYmd
    ): void {
        $year = (int) substr($ym, 0, 4);
        $month = (int) substr($ym, 4, 2);

        if ($year < 2000 || $month < 1 || $month > 12) {
            $timezone = (string) config('app.timezone', 'Asia/Tashkent');
            $now = Carbon::today($timezone);
            $year = $now->year;
            $month = $now->month;
        }

        $regionName = null;
        if ($scope === 'reg') {
            $regionName = Region::query()->find($regionId)?->getTranslation('name', 'uz');
        }

        $calendar = $this->calendarService->buildCalendar($scope, $regionId, $year, $month, $startYmd, $regionName);
        $this->telegram->answerCallbackQuery($callbackId);
        $this->sendOrEdit($chatId, $messageId, $calendar['text'], $calendar['reply_markup']);
    }

    protected function sendOrEdit(
        string|int $chatId,
        ?int $editMessageId,
        string $text,
        array $replyMarkup = []
    ): void {
        if ($editMessageId !== null) {
            $edited = $this->telegram->editMessageText($chatId, $editMessageId, $text, $replyMarkup);
            if ($edited !== false) {
                return;
            }
        }

        $this->telegram->sendMessage($chatId, $text, $replyMarkup);
    }
}
