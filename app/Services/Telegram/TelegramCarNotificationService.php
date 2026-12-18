<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Region;
use App\Services\UserService;
use Carbon\CarbonInterface;

class TelegramCarNotificationService
{
    public function __construct(
        protected TelegramService $telegram,
        protected UserService $userService,
    ) {}

    /**
     * Kamera yangi mashinani ko'rganda Telegram ruxsati bor adminlarga xabar yuboradi.
     */
    public function notifyCarEntered(string $plate, int $regionId, ?string $cameraId, CarbonInterface $detectedAt): void
    {
        if (! $this->telegram->isConfigured()) {
            return;
        }

        $chatIds = $this->userService->getTelegramAdminChatIds();

        if ($chatIds === []) {
            return;
        }

        $regionName = e(Region::query()->find($regionId)?->getTranslation('name', 'uz') ?: 'Filial');
        $camera = e($cameraId ?: 'Kamera');

        $text = "🚗 <b>Mashina yuvish joyiga kirdi</b>\n"
            ."━━━━━━━━━━━━━━━━━━━━\n"
            .'🔢 Raqam: <b>'.e($plate)."</b>\n"
            ."🏢 Filial: {$regionName}\n"
            ."📷 {$camera}\n"
            .'🕒 '.$detectedAt->format('d.m.Y H:i');

        foreach ($chatIds as $chatId) {
            $this->telegram->sendMessage($chatId, $text);
        }
    }
}
