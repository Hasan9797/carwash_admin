<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Telegram\TelegramBotHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends Controller
{
    public function __construct(
        protected TelegramBotHandler $handler,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $secret = (string) config('telegram.webhook_secret', '');
        $headerSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if ($secret === '' || $headerSecret === '' || ! hash_equals($secret, $headerSecret)) {
            Log::warning('Telegram webhook request rejected because its secret token is missing or invalid.', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $payload = $request->all();
        if (! empty($payload)) {
            $this->handler->handleUpdate($payload);
        }

        return response()->json(['ok' => true]);
    }
}
