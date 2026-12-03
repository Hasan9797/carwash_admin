<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Telegram\TelegramReportService;
use App\Services\Telegram\TelegramService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendDailyTelegramReportCommand extends Command
{
    protected $signature = 'telegram:send-daily-report';

    protected $description = 'Send daily carwash report at 20:00 to all active admins via Telegram';

    public function handle(TelegramService $telegram, TelegramReportService $reportService): int
    {
        if (! $telegram->isConfigured()) {
            $this->warn('Telegram bot token is not configured. Skipping daily report.');

            return self::SUCCESS;
        }

        $admins = User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('is_active', true)
            ->whereNotNull('chat_id')
            ->where('chat_id', '!=', '')
            ->get();

        if ($admins->isEmpty()) {
            $this->info('No active admins with Telegram chat_id found.');

            return self::SUCCESS;
        }

        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $today = Carbon::today($timezone);
        $blocks = $reportService->buildReportBlocks($today->copy()->startOfDay(), $today->copy()->endOfDay());

        foreach ($admins as $admin) {
            $telegram->sendBlocks($admin->chat_id, $blocks);
        }

        $this->info('Daily Telegram report sent to '.$admins->count().' admin(s).');

        return self::SUCCESS;
    }
}
