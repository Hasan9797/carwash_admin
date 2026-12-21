<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Order;

class TelegramOrderNotificationService
{
    public function __construct(
        protected TelegramNotificationService $notifications,
    ) {}

    /**
     * Yangi zakaz qabul qilinganda adminlarga xabar yuboradi.
     */
    public function notifyCreated(Order $order): void
    {
        $order->loadMissing(['category', 'region', 'operator', 'washer']);

        $this->notifications->notifyAdmins("✅ Zakaz qabul qilindi (#{$order->id})", [
            '🔢 Raqam' => $order->plate_number,
            '🏢 Filial' => $order->region?->getTranslation('name', 'uz'),
            '🧽 Xizmat' => $order->category?->getTranslation('name', 'uz'),
            '💰 Narxi' => format_money($order->price, false)." so'm",
            '👷 Yuvuvchi' => $order->washer_display_name,
            '🧑‍💻 Operator' => $order->operator?->name,
            '🕒 Vaqti' => $order->created_at->format('d.m.Y H:i'),
        ]);
    }
}
