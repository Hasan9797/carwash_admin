<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    protected ?string $token;

    protected string $apiUrl;

    public function __construct()
    {
        $this->token = config('telegram.bot_token');
        $this->apiUrl = rtrim((string) config('telegram.api_url', 'https://api.telegram.org/bot'), '/');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->token);
    }

    public function getBaseUrl(): string
    {
        return "{$this->apiUrl}{$this->token}";
    }

    public function sendMessage(
        string|int $chatId,
        string $text,
        array $replyMarkup = [],
        string $parseMode = 'HTML'
    ): array|bool {
        if (! $this->isConfigured()) {
            Log::info('Telegram bot token is not configured. Skipping sendMessage.', [
                'chat_id' => $chatId,
                'text' => $text,
            ]);

            return false;
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
        ];

        if (! empty($replyMarkup)) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        try {
            $response = Http::timeout(10)->post("{$this->getBaseUrl()}/sendMessage", $payload);

            if (! $response->successful()) {
                Log::warning('Telegram sendMessage failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return $response->json();
        } catch (\Throwable $e) {
            Log::warning('Telegram sendMessage exception: '.$e->getMessage());

            return false;
        }
    }

    public function editMessageText(
        string|int $chatId,
        int $messageId,
        string $text,
        array $replyMarkup = [],
        string $parseMode = 'HTML'
    ): array|bool {
        if (! $this->isConfigured()) {
            return false;
        }

        $payload = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => $parseMode,
        ];

        if (! empty($replyMarkup)) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        try {
            $response = Http::timeout(10)->post("{$this->getBaseUrl()}/editMessageText", $payload);

            return $response->successful() ? $response->json() : false;
        } catch (\Throwable $e) {
            Log::warning('Telegram editMessageText exception: '.$e->getMessage());

            return false;
        }
    }

    public function deleteMessage(string|int $chatId, int $messageId): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = Http::timeout(10)->post("{$this->getBaseUrl()}/deleteMessage", [
                'chat_id' => $chatId,
                'message_id' => $messageId,
            ]);

            return $response->successful();
        } catch (\Throwable $e) {
            // Xabar 48 soatdan eski yoki allaqachon o'chirilgan bo'lsa xatoni e'tiborsiz qoldiramiz
            Log::debug('Telegram deleteMessage ignored: '.$e->getMessage());

            return false;
        }
    }

    /**
     * @param  array<int, string>  $blocks
     * @return array<int, int>
     */
    public function sendBlocks(
        string|int $chatId,
        array $blocks,
        string $separator = "\n\n",
        array $replyMarkup = [],
        string $parseMode = 'HTML'
    ): array {
        $chunks = $this->splitBlocksByLimit($blocks, $separator, 4096);
        $messageIds = [];
        $lastIndex = count($chunks) - 1;

        foreach ($chunks as $index => $chunk) {
            $markup = ($index === $lastIndex) ? $replyMarkup : [];
            $response = $this->sendMessage($chatId, $chunk, $markup, $parseMode);
            if (is_array($response) && isset($response['result']['message_id'])) {
                $messageIds[] = (int) $response['result']['message_id'];
            }
        }

        return $messageIds;
    }

    /**
     * @param  array<int, string>  $blocks
     * @return array<int, string>
     */
    public function splitBlocksByLimit(array $blocks, string $separator = "\n\n", int $limit = 4096): array
    {
        $chunks = [];
        $current = '';

        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            if (mb_strlen($block, 'UTF-8') > $limit) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }

                $lines = explode("\n", $block);
                $lineChunk = '';
                foreach ($lines as $line) {
                    $candidate = $lineChunk === '' ? $line : "{$lineChunk}\n{$line}";
                    if (mb_strlen($candidate, 'UTF-8') > $limit) {
                        if ($lineChunk !== '') {
                            $chunks[] = $lineChunk;
                        }
                        $lineChunk = mb_substr($line, 0, $limit, 'UTF-8');
                    } else {
                        $lineChunk = $candidate;
                    }
                }
                if ($lineChunk !== '') {
                    $chunks[] = $lineChunk;
                }

                continue;
            }

            $candidate = $current === '' ? $block : "{$current}{$separator}{$block}";
            if (mb_strlen($candidate, 'UTF-8') > $limit) {
                $chunks[] = $current;
                $current = $block;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    public function answerCallbackQuery(
        string $callbackQueryId,
        ?string $text = null,
        bool $showAlert = false
    ): bool {
        if (! $this->isConfigured()) {
            return false;
        }

        $payload = [
            'callback_query_id' => $callbackQueryId,
            'show_alert' => $showAlert,
        ];

        if ($text !== null) {
            $payload['text'] = $text;
        }

        try {
            $response = Http::timeout(10)->post("{$this->getBaseUrl()}/answerCallbackQuery", $payload);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Telegram answerCallbackQuery exception: '.$e->getMessage());

            return false;
        }
    }

    public function getUpdates(int $offset = 0, int $limit = 100, int $timeout = 0): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        try {
            $response = Http::timeout($timeout + 5)->get("{$this->getBaseUrl()}/getUpdates", [
                'offset' => $offset,
                'limit' => $limit,
                'timeout' => $timeout,
            ]);

            if ($response->successful()) {
                return (array) ($response->json('result') ?? []);
            }
        } catch (\Throwable $e) {
            Log::warning('Telegram getUpdates exception: '.$e->getMessage());
        }

        return [];
    }

    public function setWebhook(string $url, ?string $secretToken = null): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'description' => 'Bot token is not configured'];
        }

        $payload = ['url' => $url];
        if (! empty($secretToken)) {
            $payload['secret_token'] = $secretToken;
        }

        try {
            $response = Http::timeout(15)->post("{$this->getBaseUrl()}/setWebhook", $payload);

            return (array) $response->json();
        } catch (\Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function deleteWebhook(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'description' => 'Bot token is not configured'];
        }

        try {
            $response = Http::timeout(15)->post("{$this->getBaseUrl()}/deleteWebhook");

            return (array) $response->json();
        } catch (\Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function getWebhookInfo(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'description' => 'Bot token is not configured'];
        }

        try {
            $response = Http::timeout(10)->get("{$this->getBaseUrl()}/getWebhookInfo");

            return (array) $response->json();
        } catch (\Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function getMe(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'description' => 'Bot token is not configured'];
        }

        try {
            $response = Http::timeout(10)->get("{$this->getBaseUrl()}/getMe");

            return (array) $response->json();
        } catch (\Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function sendOrderAssignedNotification(Order $order, User $washer): bool
    {
        if (! $washer->is_active || empty($washer->chat_id) || ! $this->isConfigured()) {
            return false;
        }

        $order->loadMissing(['category']);

        $timezone = (string) config('app.timezone', 'Asia/Tashkent');
        $categoryName = e($order->category?->getTranslation('name', 'uz') ?: '—');
        $createdAt = ($order->created_at ? $order->created_at->copy()->timezone($timezone) : Carbon::now($timezone))->format('H:i');
        $plate = e($order->plate_number);

        $text = "🆕 <b>Sizda bugun uchun yangi zakas bor</b>\n"
            ."🧼 Kategoriya: <b>{$categoryName}</b>\n"
            ."🕒 Yaratilgan vaqt: {$createdAt}\n"
            ."🚗 Mashina raqami: <code>{$plate}</code>";

        $res = $this->sendMessage($washer->chat_id, $text);

        return $res !== false;
    }
}
