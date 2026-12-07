<?php

declare(strict_types=1);

use App\DTO\OrderCreateDTO;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Services\OrderService;
use App\Services\Telegram\TelegramBotHandler;
use App\Services\Telegram\TelegramService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('telegram.bot_token', 'test_dummy_token_12345');
    config()->set('telegram.webhook_secret', 'test_webhook_secret');
    config()->set('app.timezone', 'Asia/Tashkent');

    $this->region = Region::create([
        'name_uz' => 'Yunusobod filiali',
        'name_ru' => 'Юнусабадский филиал',
        'name_crl' => 'Юнусобод филиали',
        'is_active' => true,
    ]);

    $this->secondRegion = Region::create([
        'name_uz' => 'Chilonzor filiali',
        'is_active' => true,
    ]);

    $this->category = Category::create([
        'name_uz' => 'VIP Yuvish',
        'name_ru' => 'VIP Мойка',
        'name_crl' => 'VIP Ювиш',
        'price' => 100000,
        'is_active' => true,
    ]);

    $this->admin = User::create([
        'name' => 'Admin Bot Test',
        'email' => 'admin_bot@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'chat_id' => '111222333',
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $this->operator = User::create([
        'name' => 'Operator Bot Test',
        'email' => 'operator_bot@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'chat_id' => '444555666',
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $this->washer = User::create([
        'name' => 'Yuvuvchi Bot Test',
        'email' => 'washer_bot@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::WASHER,
        'chat_id' => '777888999',
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);
});

test('unregistered user gets unauthorized message with no menu', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 999000111],
            'text' => '/start',
        ],
    ]);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 999000111
            && $request['text'] === "Sizga ruxsat berilmagan, admin bilan bog'laning"
            && str_contains((string) ($request['reply_markup'] ?? ''), 'remove_keyboard');
    });
});

test('inactive user is denied on message and callback', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $this->admin->update(['is_active' => false]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 111222333],
            'text' => '/start',
        ],
    ]);

    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_inactive',
            'from' => ['id' => 111222333],
            'data' => 'rep:period:all:0:daily',
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 10,
            ],
        ],
    ]);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['text'] === "Sizga ruxsat berilmagan, admin bilan bog'laning";
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'answerCallbackQuery')
            && $request['callback_query_id'] === 'cb_inactive'
            && $request['text'] === "Sizga ruxsat berilmagan, admin bilan bog'laning";
    });
});

test('operator and washer get restricted message on bot access and cannot use callbacks', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $order = Order::create([
        'plate_number' => '01W999WW',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'washer_name' => $this->washer->name,
        'region_id' => $this->region->id,
        'price' => $this->category->price,
        'status' => OrderStatus::IN_PROGRESS,
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 444555666],
            'text' => '/start',
        ],
    ]);

    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 777888999],
            'text' => '/start',
        ],
    ]);

    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_washer_denied',
            'from' => ['id' => 777888999],
            'data' => "finish_order_{$order->id}",
            'message' => [
                'chat' => ['id' => 777888999],
                'message_id' => 15,
            ],
        ],
    ]);

    expect($order->fresh()->status)->toBe(OrderStatus::IN_PROGRESS);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 444555666
            && $request['text'] === 'Bu bot faqat adminlar uchun';
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 777888999
            && $request['text'] === 'Bu bot faqat adminlar uchun'
            && str_contains((string) ($request['reply_markup'] ?? ''), 'remove_keyboard');
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'answerCallbackQuery')
            && $request['callback_query_id'] === 'cb_washer_denied'
            && $request['text'] === 'Bu bot faqat adminlar uchun';
    });
});

test('registered admin receives admin menu on /start', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 111222333],
            'text' => '/start',
        ],
    ]);

    Http::assertSent(function ($request) {
        $markup = (string) ($request['reply_markup'] ?? '');

        return str_contains($request->url(), 'sendMessage')
            && str_contains($markup, 'Hodimlar')
            && str_contains($markup, 'Filiallar')
            && str_contains($markup, 'Hisobotlar');
    });
});

test('operator order creation forces operator region_id even if request sends another region_id', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $response = $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '01A777AA',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->secondRegion->id, // operatorniki emas!
    ]);

    $response->assertRedirect(route('orders.index'));

    $order = Order::query()->where('plate_number', '01A777AA')->first();
    expect($order)->not->toBeNull()
        ->and($order->region_id)->toBe($this->operator->region_id);
});

test('operator without region_id cannot create an order', function () {
    $operatorWithoutRegion = User::create([
        'name' => 'No Region Operator',
        'email' => 'noregion_op@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'region_id' => null,
        'is_active' => true,
    ]);

    $response = $this->actingAs($operatorWithoutRegion)->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '01Z999ZZ',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
    ]);

    $response->assertSessionHasErrors(['region_id']);
    $this->assertDatabaseMissing('orders', ['plate_number' => '01Z999ZZ']);
});

test('order creation does not send telegram notification to washer', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $orderService = app(OrderService::class);

    $dto = new OrderCreateDTO(
        plateNumber: '01N555NN',
        categoryId: $this->category->id,
        operatorId: $this->operator->id,
        washerId: $this->washer->id,
        regionId: $this->region->id,
        carId: null,
    );

    $orderService->create($dto);

    Http::assertNothingSent();
});

test('admin can view staff and regions lists', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200),
    ]);

    $handler = app(TelegramBotHandler::class);

    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 111222333],
            'text' => '👥 Hodimlar',
        ],
    ]);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && str_contains($r['text'], 'Admin Bot Test')
        && str_contains($r['text'], 'Yuvuvchi Bot Test')
        && str_contains($r['text'], 'Yunusobod filiali'));

    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 111222333],
            'text' => '🏢 Filiallar',
        ],
    ]);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && str_contains($r['text'], 'Yunusobod filiali')
        && str_contains($r['text'], 'Chilonzor filiali'));
});

test('admin report shows region blocks with done pending cancelled counts and total sum', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 20]], 200),
    ]);

    $tz = config('app.timezone');

    Order::create([
        'plate_number' => '01R111AA',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
        'status' => OrderStatus::DONE,
        'finished_at' => Carbon::now($tz),
    ]);

    Order::create([
        'plate_number' => '01R222AA',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
        'status' => OrderStatus::NEW,
    ]);

    Order::create([
        'plate_number' => '01R333AA',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
        'status' => OrderStatus::CANCELLED,
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_rep_daily',
            'from' => ['id' => 111222333],
            'data' => 'rep:period:all:0:daily',
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 700,
            ],
        ],
    ]);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'sendMessage')
            && str_contains($r['text'], 'Hisobot: Yunusobod filiali')
            && str_contains($r['text'], 'VIP Yuvish: 3')
            && str_contains($r['text'], '✅ 1 | ⏳ 1 | ❌ 1')
            && str_contains($r['text'], "100 000 so'm");
    });
});

test('admin inline calendar validates range over 31 days and future dates then sends report and deletes calendar', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 30]], 200),
    ]);

    $tz = config('app.timezone');
    $today = Carbon::today($tz);
    $start = $today->copy()->subDays(40)->format('Ymd');
    $validStart = $today->copy()->subDays(5)->format('Ymd');
    $end = $today->format('Ymd');
    $future = $today->copy()->addDays(2)->format('Ymd');

    $handler = app(TelegramBotHandler::class);

    // Kelajak sanasi rad etiladi
    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_future',
            'from' => ['id' => 111222333],
            'data' => "rep:cal:pick:all:0:{$future}:0",
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 800,
            ],
        ],
    ]);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'answerCallbackQuery')
        && $r['callback_query_id'] === 'cb_future'
        && str_contains($r['text'] ?? '', 'Kelajak'));

    // 31 kundan oshsa alert beriladi va kalendar o'chirilmaydi
    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_over_31',
            'from' => ['id' => 111222333],
            'data' => "rep:cal:pick:all:0:{$end}:{$start}",
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 800,
            ],
        ],
    ]);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'answerCallbackQuery')
        && $r['callback_query_id'] === 'cb_over_31'
        && $r['text'] === 'Davr 1 oydan oshmasligi kerak');

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'deleteMessage'));

    // To'g'ri oraliq tanlanganda kalendar o'chiriladi va hisobot yuboriladi
    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_valid_range',
            'from' => ['id' => 111222333],
            'data' => "rep:cal:pick:reg:{$this->region->id}:{$end}:{$validStart}",
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 800,
            ],
        ],
    ]);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'deleteMessage') && (int) $r['message_id'] === 800);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && str_contains($r['text'], 'Hisobot: Yunusobod filiali'));
});

test('telegram service splits blocks over 4096 chars without cutting a region block', function () {
    $telegram = app(TelegramService::class);
    $blockA = str_repeat('A', 2500);
    $blockB = str_repeat('B', 2500);

    $chunks = $telegram->splitBlocksByLimit([$blockA, $blockB]);

    expect($chunks)->toHaveCount(2)
        ->and($chunks[0])->toBe($blockA)
        ->and($chunks[1])->toBe($blockB);
});

test('daily report command sends today report to all active admins with chat_id', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $inactiveAdmin = User::create([
        'name' => 'Inactive Admin',
        'email' => 'inactive_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'chat_id' => '999888777',
        'region_id' => $this->region->id,
        'is_active' => false,
    ]);

    Order::create([
        'plate_number' => '01S555SS',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
        'status' => OrderStatus::DONE,
        'finished_at' => Carbon::now(config('app.timezone')),
    ]);

    $this->artisan('telegram:send-daily-report')->assertSuccessful();

    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && (string) $r['chat_id'] === '111222333'
        && str_contains($r['text'], 'Hisobot: Yunusobod filiali'));

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && (string) $r['chat_id'] === (string) $inactiveAdmin->chat_id);
});

test('webhook endpoint rejects requests with invalid secret token', function () {
    $response = $this->postJson(route('api.telegram.webhook'), ['update_id' => 1], [
        'X-Telegram-Bot-Api-Secret-Token' => 'wrong_secret',
    ]);

    $response->assertForbidden();
});

test('webhook endpoint accepts requests with valid secret token', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $response = $this->postJson(route('api.telegram.webhook'), [
        'update_id' => 101,
        'message' => [
            'chat' => ['id' => 111222333],
            'text' => '/start',
        ],
    ], [
        'X-Telegram-Bot-Api-Secret-Token' => 'test_webhook_secret',
    ]);

    $response->assertOk()
        ->assertJson(['ok' => true]);
});
