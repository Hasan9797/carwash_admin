<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Command;

class CompleteExpiredOrdersCommand extends Command
{
    protected $signature = 'orders:complete-expired';

    protected $description = 'Kategoriyada belgilangan vaqti o\'tgan jarayondagi zakazlarni yakunlash';

    public function handle(OrderService $orderService): int
    {
        $this->info("Yakunlandi: {$orderService->completeExpired()}");

        return self::SUCCESS;
    }
}
