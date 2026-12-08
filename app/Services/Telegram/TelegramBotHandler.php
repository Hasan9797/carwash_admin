<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Region;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TelegramBotHandler
{
    private const ACTIVE_BOT_MESSAGES_CACHE_PREFIX = 'telegram:active-bot-messages:';

    private const MAIN_MENU_MESSAGE_CACHE_PREFIX = 'telegram:main-menu-message:';

    public function __construct(
        protected TelegramService $telegram,
        protected TelegramReportService $reportService,
        protected TelegramCalendarService $calendarService,
    ) {}

    public function handleUpdate(array $update): void
    {
        try {
            if (isset($update['callback_query'])) {
                $callbackQuery = $update['callback_query'];
                if (! is_array($callbackQuery)) {
                    Log::warning('Invalid Telegram callback query payload.');

                    return;
                }

                $callbackMessage = is_array($callbackQuery['message'] ?? null) ? $callbackQuery['message'] : [];
                $callbackChat = is_array($callbackMessage['chat'] ?? null) ? $callbackMessage['chat'] : [];
                $callbackFrom = is_array($callbackQuery['from'] ?? null) ? $callbackQuery['from'] : [];
                $fromId = $this->telegramId($callbackFrom['id'] ?? null);
                $messageChatId = $this->telegramId($callbackChat['id'] ?? null);

                if (
                    $fromId === null
                    || $messageChatId === null
                    || (string) $fromId !== (string) $messageChatId
                    || ! User::isTelegramAllowedAdminChat($fromId)
                ) {
                    $this->denyCallback($callbackQuery, 'Telegram chat is not an allowed private admin chat.');

                    return;
                }

                $this->handleCallbackQuery($callbackQuery);

                return;
            }

            if (isset($update['message'])) {
                $message = $update['message'];
                if (! is_array($message)) {
                    Log::warning('Invalid Telegram message payload.');

                    return;
                }

                $messageChat = is_array($message['chat'] ?? null) ? $message['chat'] : [];
                $chatId = $this->telegramId($messageChat['id'] ?? null);

                if ($chatId !== null && User::isTelegramAllowedAdminChat($chatId)) {
                    $this->handleMessage($message);
                } else {
                    $this->handleUnregisteredMessage($message);
                }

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

        if (! $user || ! $user->is_active || ! $user->isAdmin() || ! $user->telegram_allowed) {
            $this->telegram->sendMessage(
                $chatId,
                'Sizga ruxsat berilmagan',
                ['remove_keyboard' => true]
            );

            return;
        }

        $messageId = is_int($message['message_id'] ?? null) ? $message['message_id'] : null;
        if ($text === '/start') {
            $this->prepareFreshAdminFlow($chatId, $messageId);
            $this->sendStartGreeting($user, $chatId);

            return;
        }

        $this->handleAdminCommand($chatId, $text, $messageId);
    }

    protected function handleCallbackQuery(array $callbackQuery): void
    {
        $callbackId = (string) ($callbackQuery['id'] ?? '');
        $fromId = $callbackQuery['from']['id'] ?? null;
        $data = (string) ($callbackQuery['data'] ?? '');
        $message = $callbackQuery['message'] ?? null;
        $chatId = $message['chat']['id'] ?? $fromId;
        $messageId = isset($message['message_id']) ? (int) $message['message_id'] : null;

        if (str_starts_with($data, 'rep:')) {
            $this->handleAdminReportCallback($chatId, $messageId, $callbackId, $data);

            return;
        }

        $this->telegram->answerCallbackQuery($callbackId);
    }

    protected function handleUnregisteredMessage(array $message): void
    {
        $messageChat = is_array($message['chat'] ?? null) ? $message['chat'] : [];
        $messageFrom = is_array($message['from'] ?? null) ? $message['from'] : [];
        $chatId = $this->telegramId($messageChat['id'] ?? null);
        $fromId = $this->telegramId($messageFrom['id'] ?? null);
        if ($chatId === null || $fromId === null) {
            $this->logUnauthorizedAttempt($chatId, $fromId, 'missing chat or sender id');

            return;
        }

        if (! $this->isPrivateChat($chatId, $fromId)) {
            $this->denyMessage($chatId, $fromId, 'phone linking must happen in a private chat');

            return;
        }

        $text = is_string($message['text'] ?? null) ? trim($message['text']) : '';
        if ($text === '/start' && ! isset($message['contact'])) {
            $this->telegram->sendMessage($chatId, 'Telefon raqamingizni yuboring', [
                'keyboard' => [[
                    ['text' => '📱 Kontaktni yuborish', 'request_contact' => true],
                ]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
            ]);

            return;
        }

        $contact = $message['contact'] ?? null;
        if (is_array($contact)) {
            $contactUserId = $this->telegramId($contact['user_id'] ?? null);
            if ($contactUserId === null || (string) $contactUserId !== (string) $fromId) {
                $this->denyMessage($chatId, $fromId, 'contact does not belong to sender');

                return;
            }

            $phoneInput = $contact['phone_number'] ?? null;
        } else {
            $phoneInput = $text;
        }

        $phone = normalize_phone($phoneInput);
        if ($phone === null) {
            $this->denyMessage($chatId, $fromId, 'invalid phone number');

            return;
        }

        $matches = User::query()->where('phone', $phone)->get();
        if ($matches->count() !== 1) {
            $this->denyMessage($chatId, $fromId, 'phone did not identify one user');

            return;
        }

        $admin = $matches->first();
        if (! $admin->isAdmin() || ! $admin->is_active || ! $admin->telegram_allowed) {
            $this->denyMessage($chatId, $fromId, 'phone belongs to a user without Telegram access');

            return;
        }

        if ($admin->chat_id !== null && (string) $admin->chat_id !== (string) $chatId) {
            $this->denyMessage($chatId, $fromId, 'admin is already linked to another Telegram chat');

            return;
        }

        $existingBinding = User::query()->where('chat_id', (string) $chatId)->first();
        if ($existingBinding !== null && $existingBinding->id !== $admin->id) {
            $this->denyMessage($chatId, $fromId, 'Telegram chat is already linked to another user');

            return;
        }

        try {
            $saved = $admin->forceFill(['chat_id' => (string) $chatId])->save();
        } catch (QueryException) {
            $this->denyMessage($chatId, $fromId, 'Telegram chat binding conflicts with another account');

            return;
        }

        if (! $saved) {
            $this->denyMessage($chatId, $fromId, 'Telegram chat binding could not be saved');

            return;
        }

        $this->sendStartGreeting($admin, $chatId, true);
    }

    protected function denyMessage(string|int $chatId, string|int $fromId, string $reason): void
    {
        $this->logUnauthorizedAttempt($chatId, $fromId, $reason);
        $this->telegram->sendMessage($chatId, 'Sizga ruxsat berilmagan', ['remove_keyboard' => true]);
    }

    protected function denyCallback(array $callbackQuery, string $reason): void
    {
        $callbackMessage = is_array($callbackQuery['message'] ?? null) ? $callbackQuery['message'] : [];
        $callbackChat = is_array($callbackMessage['chat'] ?? null) ? $callbackMessage['chat'] : [];
        $callbackFrom = is_array($callbackQuery['from'] ?? null) ? $callbackQuery['from'] : [];
        $callbackId = is_string($callbackQuery['id'] ?? null) ? $callbackQuery['id'] : '';
        $chatId = $this->telegramId($callbackChat['id'] ?? null);
        $fromId = $this->telegramId($callbackFrom['id'] ?? null);

        $this->logUnauthorizedAttempt($chatId, $fromId, $reason);
        if ($callbackId !== '') {
            $this->telegram->answerCallbackQuery($callbackId, 'Sizga ruxsat berilmagan', true);
        }

        if ($chatId !== null) {
            $this->telegram->sendMessage($chatId, 'Sizga ruxsat berilmagan', ['remove_keyboard' => true]);
        }
    }

    protected function logUnauthorizedAttempt(string|int|null $chatId, string|int|null $fromId, string $reason): void
    {
        Log::warning('Unauthorized Telegram bot authentication attempt.', [
            'chat_id' => $chatId,
            'telegram_user_id' => $fromId,
            'reason' => $reason,
        ]);
    }

    protected function isPrivateChat(string|int $chatId, string|int $fromId): bool
    {
        return (string) $chatId === (string) $fromId;
    }

    protected function telegramId(mixed $value): string|int|null
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return null;
    }

    protected function sendStartGreeting(User $user, string|int $chatId, bool $justConnected = false): void
    {
        $name = e($user->name);

        $keyboard = [
            'keyboard' => [
                [['text' => '👥 Hodimlar'], ['text' => '🏢 Filiallar']],
                [['text' => '📊 Hisobotlar']],
            ],
            'resize_keyboard' => true,
            'is_persistent' => true,
        ];

        $text = $justConnected
            ? "CAR WASH hisobot botiga ulandingiz!\nKerakli bo'limni tanlang:"
            : "Assalomu alaykum, <b>{$name}</b>!\nKerakli bo'limni tanlang:";

        $cacheKey = $this->mainMenuMessageCacheKey($chatId);
        $previousMessageId = Cache::get($cacheKey);
        Cache::forget($cacheKey);

        if (is_int($previousMessageId)) {
            $this->telegram->deleteMessage($chatId, $previousMessageId);
        }

        $response = $this->telegram->sendMessage($chatId, $text, $keyboard);
        $messageId = is_array($response) ? ($response['result']['message_id'] ?? null) : null;

        if (is_int($messageId)) {
            Cache::put($cacheKey, $messageId, now()->addDay());
        }
    }

    protected function handleAdminCommand(
        string|int $chatId,
        string $text,
        ?int $incomingMessageId = null
    ): void {
        if (in_array($text, ['👥 Hodimlar', 'Hodimlar'], true)) {
            $replaceMessageId = $this->prepareAdminListTransition($chatId, $incomingMessageId);
            $this->sendAdminUsersList($chatId, $replaceMessageId);

            return;
        }

        if (in_array($text, ['🏢 Filiallar', 'Filiallar'], true)) {
            $replaceMessageId = $this->prepareAdminListTransition($chatId, $incomingMessageId);
            $this->sendAdminRegionsList($chatId, $replaceMessageId);

            return;
        }

        if (in_array($text, ['📊 Hisobotlar', 'Hisobotlar'], true)) {
            $this->prepareFreshAdminFlow($chatId, $incomingMessageId);
            $this->sendAdminReportScopeMenu($chatId);

            return;
        }

        $this->telegram->sendMessage(
            $chatId,
            'Iltimos, menyu tugmalaridan birini tanlang.'
        );
    }

    protected function sendAdminUsersList(string|int $chatId, ?int $replaceMessageId = null): void
    {
        $users = User::query()
            ->with('region')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        if ($users->isEmpty()) {
            $this->replaceMessage($chatId, null, '👥 Hodimlar topilmadi.');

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

        $this->replaceActiveBlocks($chatId, $replaceMessageId, $lines, "\n");
    }

    protected function sendAdminRegionsList(string|int $chatId, ?int $replaceMessageId = null): void
    {
        $regions = Region::query()
            ->orderBy('id')
            ->get();

        if ($regions->isEmpty()) {
            $this->replaceMessage($chatId, null, '🏢 Filiallar topilmadi.');

            return;
        }

        $lines = ["🏢 <b>Filiallar ({$regions->count()} ta)</b>"];

        foreach ($regions as $region) {
            $statusIcon = $region->is_active ? '✅' : '🚫';
            $name = e($region->getTranslation('name', 'uz'));
            $lines[] = "{$statusIcon} <b>{$name}</b>";
        }

        $this->replaceActiveBlocks($chatId, $replaceMessageId, $lines, "\n");
    }

    protected function sendAdminReportScopeMenu(string|int $chatId, ?int $replaceMessageId = null): void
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

        $this->replaceMessage($chatId, $replaceMessageId, $text, $markup);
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
            $this->replaceMessage($chatId, $messageId, '🏢 <b>Filialni tanlang:</b>', ['inline_keyboard' => $rows]);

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
            $this->telegram->answerCallbackQuery($callbackId);

            $from = match ($period) {
                'weekly' => $today->copy()->subDays(6)->startOfDay(),
                'monthly' => $today->copy()->subDays(29)->startOfDay(),
                default => $today->copy()->startOfDay(),
            };
            $to = $today->copy()->endOfDay();

            $targetRegionId = $scope === 'reg' ? $regionId : null;
            $blocks = $this->reportService->buildReportBlocks($from, $to, $targetRegionId);

            $this->replaceWithBlocks($chatId, $messageId, $blocks);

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

            $targetRegionId = $scope === 'reg' ? $regionId : null;
            $blocks = $this->reportService->buildReportBlocks(
                $startDate,
                $pickedDate->copy()->endOfDay(),
                $targetRegionId
            );

            $this->replaceWithBlocks($chatId, $messageId, $blocks);

            return;
        }

        $this->telegram->answerCallbackQuery($callbackId);
    }

    protected function sendPeriodMenu(
        string|int $chatId,
        ?int $replaceMessageId,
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

        $this->replaceMessage($chatId, $replaceMessageId, "{$title}\nDavrni tanlang:", $markup);
    }

    protected function renderCalendar(
        string|int $chatId,
        ?int $replaceMessageId,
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

        $this->telegram->answerCallbackQuery($callbackId);
        $calendar = $this->calendarService->buildCalendar($scope, $regionId, $year, $month, $startYmd, $regionName);
        $this->replaceMessage($chatId, $replaceMessageId, $calendar['text'], $calendar['reply_markup']);
    }

    protected function replaceMessage(
        string|int $chatId,
        ?int $replaceMessageId,
        string $text,
        array $replyMarkup = []
    ): void {
        if ($replaceMessageId !== null) {
            $edited = $this->telegram->editMessageText($chatId, $replaceMessageId, $text, $replyMarkup);
            if ($edited !== false) {
                $this->rememberActiveBotMessages($chatId, [$replaceMessageId]);

                return;
            }

            $this->telegram->deleteMessage($chatId, $replaceMessageId);
        }

        $response = $this->telegram->sendMessage($chatId, $text, $replyMarkup);
        $messageId = is_array($response) ? ($response['result']['message_id'] ?? null) : null;
        $this->rememberActiveBotMessages(
            $chatId,
            is_int($messageId) ? [$messageId] : []
        );
    }

    protected function replaceWithBlocks(string|int $chatId, ?int $replaceMessageId, array $blocks): void
    {
        if ($replaceMessageId !== null) {
            $edited = $this->telegram->editMessageText(
                $chatId,
                $replaceMessageId,
                implode("\n\n", $blocks),
                ['inline_keyboard' => []],
                'HTML'
            );
            if ($edited !== false) {
                $this->rememberActiveBotMessages($chatId, [$replaceMessageId]);

                return;
            }

            $this->telegram->deleteMessage($chatId, $replaceMessageId);
        }

        $messageIds = $this->telegram->sendBlocks($chatId, $blocks, parseMode: 'HTML');
        $this->rememberActiveBotMessages($chatId, $messageIds);
    }

    protected function replaceActiveBlocks(
        string|int $chatId,
        ?int $replaceMessageId,
        array $blocks,
        string $separator = "\n\n"
    ): void {
        $chunks = $this->telegram->splitBlocksByLimit($blocks, $separator, 4096);
        $messageIds = [];
        $firstChunkIndex = 0;

        if ($replaceMessageId !== null && isset($chunks[0])) {
            $edited = $this->telegram->editMessageText(
                $chatId,
                $replaceMessageId,
                $chunks[0],
                ['inline_keyboard' => []],
                'HTML'
            );

            if ($edited !== false) {
                $messageIds[] = $replaceMessageId;
                $firstChunkIndex = 1;
            } else {
                $this->telegram->deleteMessage($chatId, $replaceMessageId);
            }
        } elseif ($replaceMessageId !== null) {
            $this->telegram->deleteMessage($chatId, $replaceMessageId);
        }

        for ($index = $firstChunkIndex; $index < count($chunks); $index++) {
            $response = $this->telegram->sendMessage($chatId, $chunks[$index], parseMode: 'HTML');
            $messageId = is_array($response) ? ($response['result']['message_id'] ?? null) : null;

            if (is_int($messageId)) {
                $messageIds[] = $messageId;
            }
        }

        $this->rememberActiveBotMessages($chatId, $messageIds);
    }

    protected function prepareAdminListTransition(string|int $chatId, ?int $incomingMessageId): ?int
    {
        if ($incomingMessageId !== null) {
            $this->telegram->deleteMessage($chatId, $incomingMessageId);
        }

        $cacheKey = $this->activeBotMessagesCacheKey($chatId);
        $activeMessageIds = Cache::get($cacheKey, []);
        Cache::forget($cacheKey);

        if (! is_array($activeMessageIds)) {
            return null;
        }

        $activeMessageIds = array_values(array_filter(
            $activeMessageIds,
            fn (mixed $messageId): bool => is_int($messageId) && $messageId > 0
        ));
        $replaceMessageId = array_shift($activeMessageIds);

        foreach ($activeMessageIds as $messageId) {
            $this->telegram->deleteMessage($chatId, $messageId);
        }

        return is_int($replaceMessageId) ? $replaceMessageId : null;
    }

    protected function prepareFreshAdminFlow(string|int $chatId, ?int $incomingMessageId): void
    {
        if ($incomingMessageId !== null) {
            $this->telegram->deleteMessage($chatId, $incomingMessageId);
        }

        $this->deleteActiveBotMessages($chatId);
    }

    /**
     * @param  array<int, string>  $blocks
     */
    protected function sendActiveBlocks(string|int $chatId, array $blocks, string $separator = "\n\n"): void
    {
        $messageIds = $this->telegram->sendBlocks($chatId, $blocks, $separator);
        $this->rememberActiveBotMessages($chatId, $messageIds);
    }

    protected function deleteActiveBotMessages(string|int $chatId): void
    {
        $cacheKey = $this->activeBotMessagesCacheKey($chatId);
        $messageIds = Cache::get($cacheKey, []);
        Cache::forget($cacheKey);

        if (! is_array($messageIds)) {
            return;
        }

        foreach ($messageIds as $messageId) {
            if (is_int($messageId)) {
                $this->telegram->deleteMessage($chatId, $messageId);
            }
        }
    }

    /**
     * @param  array<int, int>  $messageIds
     */
    protected function rememberActiveBotMessages(string|int $chatId, array $messageIds): void
    {
        $cacheKey = $this->activeBotMessagesCacheKey($chatId);
        $messageIds = array_values(array_unique(array_filter(
            $messageIds,
            fn (int $messageId): bool => $messageId > 0
        )));

        if ($messageIds === []) {
            Cache::forget($cacheKey);

            return;
        }

        Cache::put($cacheKey, $messageIds, now()->addDay());
    }

    protected function activeBotMessagesCacheKey(string|int $chatId): string
    {
        return self::ACTIVE_BOT_MESSAGES_CACHE_PREFIX.$chatId;
    }

    protected function mainMenuMessageCacheKey(string|int $chatId): string
    {
        return self::MAIN_MENU_MESSAGE_CACHE_PREFIX.$chatId;
    }
}
