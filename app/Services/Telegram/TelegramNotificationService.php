<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Services\UserService;

/**
 * Telegram ruxsati bor adminlarga xabar yuborishning yagona nuqtasi.
 */
class TelegramNotificationService
{
    public function __construct(
        protected TelegramService $telegram,
        protected UserService $userService,
    ) {}

    /**
     * Sarlavha va "nom: qiymat" qatorlaridan xabar tuzadi. HTML belgilar shu yerda ekranlanadi,
     * bo'sh qiymatli qatorlar tashlab ketiladi.
     *
     * @param  array<string, string|int|null>  $fields
     */
    public function notifyAdmins(string $title, array $fields = []): void
    {
        if (! $this->telegram->isConfigured()) {
            return;
        }

        $lines = ['<b>'.e($title).'</b>', '━━━━━━━━━━━━━━━━━━━━'];

        foreach ($fields as $label => $value) {
            if ($value !== null && $value !== '') {
                $lines[] = e($label).': <b>'.e((string) $value).'</b>';
            }
        }

        $text = implode("\n", $lines);

        foreach ($this->userService->getTelegramAdminChatIds() as $chatId) {
            $this->telegram->sendMessage($chatId, $text);
        }
    }
}
