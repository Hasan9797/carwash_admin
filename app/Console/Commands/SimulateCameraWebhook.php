<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DTO\CarWebhookDTO;
use App\Services\CarService;
use App\Services\RegionService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SimulateCameraWebhook extends Command
{
    protected $signature = 'camera:simulate 
                            {plate? : Avtomobil davlat raqami (masalan: 01A777AA)}
                            {--ip=127.0.0.1 : Kamera IP manzili (filialga biriktirilgan)}';

    protected $description = 'Kamera webhook orqali avtomobil kelishini simulyatsiya qilish';

    public function handle(CarService $carService, RegionService $regionService): int
    {
        $plate = $this->argument('plate');
        if (! $plate) {
            $regions = ['01', '10', '30', '40', '60', '80'];
            $letters = chr(rand(65, 90)).chr(rand(65, 90)).chr(rand(65, 90));
            $numbers = sprintf('%03d', rand(100, 999));
            $plate = $regions[array_rand($regions)].$numbers.$letters;
        }

        $ip = (string) $this->option('ip');
        $regionId = $regionService->regionsGetCameraIps()[$ip] ?? null;
        if ($regionId === null) {
            $this->error("{$ip} hech qaysi filialga biriktirilmagan.");

            return self::FAILURE;
        }

        $result = $carService->registerFromCamera(
            new CarWebhookDTO(plateNumber: $plate, detectedAt: Carbon::now()),
            $regionId,
        );

        if ($result['created']) {
            $this->info("✓ {$result['plate_number']} navbatga qo'shildi (1 daqiqa ichida DB ga yoziladi).");
        } else {
            $this->warn("! Dublikat: {$result['plate_number']} oxirgi daqiqalarda kelgan edi.");
        }

        return self::SUCCESS;
    }
}
