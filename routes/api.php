<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CameraWebhookController;
use App\Http\Controllers\Api\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/camera/anpr', [CameraWebhookController::class, 'handle'])
    ->middleware('camera.ip');

Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handle'])
    ->name('api.telegram.webhook');
