<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CarService;
use Illuminate\Console\Command;

class FlushPendingCarsCommand extends Command
{
    protected $signature = 'cars:flush-pending';

    protected $description = 'Kameradan kelib Redis da turgan mashinalarni cars jadvaliga yozish';

    public function handle(CarService $carService): int
    {
        $this->info("Yozildi: {$carService->flushPending()}");

        return self::SUCCESS;
    }
}
