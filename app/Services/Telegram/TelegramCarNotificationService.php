<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Region;
use Carbon\CarbonInterface;

class TelegramCarNotificationService
{
    public function __construct(
        protected TelegramNotificationService $notifications,
    ) {}

    /**
     * Kamera yangi mashinani ko'rganda adminlarga xabar yuboradi.
     * Hozircha chaqirilmaydi (CarService::registerFromCamera da kommentga olingan).
     */
    public function notifyCarEntered(string $plate, int $regionId, ?string $cameraId, CarbonInterface $detectedAt): void
    {
        $this->notifications->notifyAdmins('🚗 Mashina yuvish joyiga kirdi', [
            '🔢 Raqam' => $plate,
            '🏢 Filial' => Region::query()->find($regionId)?->getTranslation('name', 'uz') ?: 'Filial',
            '📷 Kamera' => $cameraId,
            '🕒 Vaqti' => $detectedAt->format('d.m.Y H:i'),
        ]);
    }
}
