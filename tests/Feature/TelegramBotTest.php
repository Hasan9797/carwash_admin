<?php

declare(strict_types=1);

use App\DTO\OrderCreateDTO;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Services\OrderService;
use App\Services\Telegram\TelegramBotHandler;
use App\Services\Telegram\TelegramReportService;
use App\Services\Telegram\TelegramService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config()->set('telegram.bot_token', 'test_dummy_token_12345');
    config()->set('telegram.webhook_secret', 'test_webhook_secret');
    config()->set('app.timezone', 'Asia/Tashkent');
    Cache::forget('telegram:active-bot-messages:111222333');
    Cache::forget('telegram:main-menu-message:111222333');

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
        'phone' => '998901112233',
        'chat_id' => '111222333',
        'region_id' => $this->region->id,
        'is_active' => true,
        'telegram_allowed' => true,
    ]);

    $this->operator = User::create([
        'name' => 'Operator Bot Test',
        'email' => 'operator_bot@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'phone' => '998901112244',
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $this->washer = User::create([
        'name' => 'Yuvuvchi Bot Test',
        'email' => 'washer_bot@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::WASHER,
        'phone' => '998901112255',
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);
});

test('unlinked user is asked to share a contact after /start', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 999000111],
            'from' => ['id' => 999000111],
            'text' => '/start',
        ],
    ]);

    Http::assertSent(function ($request) {
        $keyboard = (string) ($request['reply_markup'] ?? '');

        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 999000111
            && $request['text'] === 'Telefon raqamingizni yuboring'
            && str_contains($keyboard, 'request_contact');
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
            'from' => ['id' => 111222333],
            'text' => '+998 90 111-22-33',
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
            && $request['text'] === 'Sizga ruxsat berilmagan'
            && str_contains((string) ($request['reply_markup'] ?? ''), 'remove_keyboard');
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'answerCallbackQuery')
            && $request['callback_query_id'] === 'cb_inactive'
            && $request['text'] === 'Sizga ruxsat berilmagan';
    });
});

test('operators and washers cannot access admin bot features or finish orders', function () {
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
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 444555666],
            'from' => ['id' => 444555666],
            'text' => '+998901112244',
        ],
    ]);

    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 777888999],
            'from' => ['id' => 777888999],
            'text' => '+998901112255',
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

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 444555666
            && $request['text'] === 'Sizga ruxsat berilmagan';
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 777888999
            && $request['text'] === 'Sizga ruxsat berilmagan'
            && str_contains((string) ($request['reply_markup'] ?? ''), 'remove_keyboard');
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'answerCallbackQuery')
            && $request['callback_query_id'] === 'cb_washer_denied'
            && $request['text'] === 'Sizga ruxsat berilmagan';
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 777888999
            && $request['text'] === 'Sizga ruxsat berilmagan'
            && str_contains((string) ($request['reply_markup'] ?? ''), 'remove_keyboard');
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
        $keyboard = json_decode($markup, true);

        return str_contains($request->url(), 'sendMessage')
            && str_contains($markup, 'Hodimlar')
            && str_contains($markup, 'Filiallar')
            && str_contains($markup, 'Hisobotlar')
            && ($keyboard['is_persistent'] ?? false) === true;
    });
});

test('admin can connect by sharing their own Telegram contact', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $admin = User::create([
        'name' => 'Phone Linked Admin',
        'email' => 'phone_linked_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551122',
        'is_active' => true,
        'telegram_allowed' => true,
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 888777666],
            'from' => ['id' => 888777666],
            'text' => '/start',
        ],
    ]);
    $handler->handleUpdate([
        'message' => [
            'chat' => ['id' => 888777666],
            'from' => ['id' => 888777666],
            'contact' => [
                'user_id' => 888777666,
                'phone_number' => '+998 90 555-11-22',
            ],
        ],
    ]);

    expect($admin->fresh()->chat_id)->toBe('888777666')
        ->and(User::isTelegramAllowedAdminChat('888777666'))->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && $request['text'] === 'Telefon raqamingizni yuboring'
        && str_contains((string) $request['reply_markup'], 'request_contact'));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && str_contains($request['text'], 'CAR WASH hisobot botiga ulandingiz')
        && str_contains((string) $request['reply_markup'], 'Hisobotlar'));
});

test('admin can connect by typing their phone number manually', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $admin = User::create([
        'name' => 'Manual Phone Admin',
        'email' => 'manual_phone_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551133',
        'is_active' => true,
        'telegram_allowed' => true,
    ]);

    app(TelegramBotHandler::class)->handleUpdate([
        'message' => [
            'chat' => ['id' => 888777665],
            'from' => ['id' => 888777665],
            'text' => '905551133',
        ],
    ]);

    expect($admin->fresh()->chat_id)->toBe('888777665');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && str_contains($request['text'], 'CAR WASH hisobot botiga ulandingiz'));
});

test('contact owned by another Telegram account is rejected and logged', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);
    Log::spy();

    $admin = User::create([
        'name' => 'Mismatched Contact Admin',
        'email' => 'mismatched_contact_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551144',
        'is_active' => true,
        'telegram_allowed' => true,
    ]);

    app(TelegramBotHandler::class)->handleUpdate([
        'message' => [
            'chat' => ['id' => 888777664],
            'from' => ['id' => 888777664],
            'contact' => [
                'user_id' => 888777663,
                'phone_number' => '+998 90 555-11-44',
            ],
        ],
    ]);

    expect($admin->fresh()->chat_id)->toBeNull();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && $request['text'] === 'Sizga ruxsat berilmagan'
        && str_contains((string) $request['reply_markup'], 'remove_keyboard'));
    Log::shouldHaveReceived('warning')->once();
});

test('inactive, unapproved, washer, and already-linked phone accounts cannot connect', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $inactiveAdmin = User::create([
        'name' => 'Inactive Phone Admin',
        'email' => 'inactive_phone_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551155',
        'is_active' => false,
        'telegram_allowed' => true,
    ]);
    $unapprovedAdmin = User::create([
        'name' => 'Unapproved Phone Admin',
        'email' => 'unapproved_phone_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551166',
        'is_active' => true,
        'telegram_allowed' => false,
    ]);
    $linkedAdmin = User::create([
        'name' => 'Already Linked Admin',
        'email' => 'already_linked_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551177',
        'chat_id' => '888777661',
        'is_active' => true,
        'telegram_allowed' => true,
    ]);
    $boundChatUser = User::create([
        'name' => 'Bound Chat User',
        'email' => 'bound_chat_user@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'chat_id' => '888777655',
        'is_active' => true,
    ]);

    $handler = app(TelegramBotHandler::class);
    foreach ([
        ['chat_id' => 888777660, 'phone' => '905551155'],
        ['chat_id' => 888777659, 'phone' => '905551166'],
        ['chat_id' => 888777658, 'phone' => '901112255'],
        ['chat_id' => 888777657, 'phone' => '905551177'],
        ['chat_id' => 888777655, 'phone' => '905551188'],
        ['chat_id' => 888777654, 'phone' => '900000000'],
    ] as $attempt) {
        $handler->handleUpdate([
            'message' => [
                'chat' => ['id' => $attempt['chat_id']],
                'from' => ['id' => $attempt['chat_id']],
                'text' => $attempt['phone'],
            ],
        ]);
    }

    expect($inactiveAdmin->fresh()->chat_id)->toBeNull()
        ->and($unapprovedAdmin->fresh()->chat_id)->toBeNull()
        ->and($linkedAdmin->fresh()->chat_id)->toBe('888777661')
        ->and($boundChatUser->fresh()->chat_id)->toBe('888777655')
        ->and($this->washer->fresh()->chat_id)->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && $request['text'] === 'Sizga ruxsat berilmagan'
        && str_contains((string) $request['reply_markup'], 'remove_keyboard'));
});

test('Telegram admin allowlist cache clears when access-relevant user data changes', function () {
    $admin = User::create([
        'name' => 'Cached Telegram Admin',
        'email' => 'cached_telegram_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'phone' => '998905551188',
        'chat_id' => '888777656',
        'is_active' => true,
        'telegram_allowed' => true,
    ]);

    expect(User::getTelegramAllowedAdminChatIds())->toContain('888777656')
        ->and(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeTrue();

    $admin->update(['phone' => '998905551199']);
    expect(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeFalse();

    expect(User::getTelegramAllowedAdminChatIds())->toContain('888777656');
    $admin->update(['role' => UserRole::OPERATOR]);
    expect(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeFalse()
        ->and(User::getTelegramAllowedAdminChatIds())->not->toContain('888777656');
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

    Http::assertSent(fn ($r) => str_contains($r->url(), 'editMessageText')
        && (int) $r['message_id'] === 10
        && str_contains($r['text'], 'Yunusobod filiali')
        && str_contains($r['text'], 'Chilonzor filiali'));
});

test('admin report shows region blocks with order counts and total sum', function () {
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
    ]);

    Order::create([
        'plate_number' => '01R222AA',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
    ]);

    Order::create([
        'plate_number' => '01R333AA',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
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
        return str_contains($r->url(), 'editMessageText')
            && (int) $r['message_id'] === 700
            && $r['parse_mode'] === 'HTML'
            && str_contains($r['text'], '📊 <b>KUNLIK HISOBOT — Yunusobod filiali</b>')
            && str_contains($r['text'], '📅 <i>')
            && str_contains($r['text'], '━━━━━━━━━━━━━━━━━━━━')
            && str_contains($r['text'], '🚗 <b>VIP Yuvish</b> — <b>3 ta</b>')
            && str_contains($r['text'], '💰 <b>Jami tushum:</b>')
            && str_contains($r['text'], '<code>300 000 so\'m</code>')
            && str_contains($r['text'], '👷 <b>Hodimlar ulushi (40%):</b> <code>120 000 so\'m</code>')
            && str_contains($r['text'], '📈 <b>Qolgan foyda (60%):</b> <code>180 000 so\'m</code>');
    });
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'sendMessage'));
});

test('branch selection and back button edit the same report menu message', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 21]], 200),
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_scope_region',
            'from' => ['id' => 111222333],
            'data' => 'rep:scope:region',
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 700,
            ],
        ],
    ]);
    $handler->handleUpdate([
        'callback_query' => [
            'id' => 'cb_scope_root',
            'from' => ['id' => 111222333],
            'data' => 'rep:scope:root',
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 700,
            ],
        ],
    ]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
        && (int) $request['message_id'] === 700
        && str_contains($request['text'], 'Filialni tanlang:')
        && str_contains((string) $request['reply_markup'], 'rep:reg:'));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
        && (int) $request['message_id'] === 700
        && str_contains($request['text'], 'Hisobotlar')
        && str_contains((string) $request['reply_markup'], 'rep:scope:region'));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'answerCallbackQuery')
        && $request['callback_query_id'] === 'cb_scope_region');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'answerCallbackQuery')
        && $request['callback_query_id'] === 'cb_scope_root');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sendMessage'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'deleteMessage'));
});

test('report menu falls back to delete and send when editing fails', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'editMessageText')) {
            return Http::response(['ok' => false, 'description' => 'message is not modified'], 400);
        }

        return Http::response(['ok' => true, 'result' => ['message_id' => 21]], 200);
    });

    app(TelegramBotHandler::class)->handleUpdate([
        'callback_query' => [
            'id' => 'cb_scope_all_fallback',
            'from' => ['id' => 111222333],
            'data' => 'rep:scope:all',
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 701,
            ],
        ],
    ]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
        && (int) $request['message_id'] === 701);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
        && (int) $request['message_id'] === 701);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && str_contains($request['text'], 'Barcha filiallar')
        && str_contains($request['text'], 'Davrni tanlang:'));
});

test('report callback falls back to split messages when report editing fails', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'editMessageText')) {
            return Http::response(['ok' => false, 'description' => 'message is too long'], 400);
        }

        return Http::response(['ok' => true, 'result' => ['message_id' => 22]], 200);
    });

    app(TelegramBotHandler::class)->handleUpdate([
        'callback_query' => [
            'id' => 'cb_report_fallback',
            'from' => ['id' => 111222333],
            'data' => 'rep:period:all:0:daily',
            'message' => [
                'chat' => ['id' => 111222333],
                'message_id' => 702,
            ],
        ],
    ]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
        && (int) $request['message_id'] === 702);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
        && (int) $request['message_id'] === 702);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && str_contains($request['text'], 'KUNLIK HISOBOT'));
});

test('fresh report reply-keyboard command deletes the incoming and previous active messages', function () {
    Cache::forget('telegram:active-bot-messages:111222333');
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 900]], 200),
    ]);

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'message_id' => 101,
            'chat' => ['id' => 111222333],
            'text' => '📊 Hisobotlar',
        ],
    ]);
    $handler->handleUpdate([
        'message' => [
            'message_id' => 102,
            'chat' => ['id' => 111222333],
            'text' => '📊 Hisobotlar',
        ],
    ]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
        && (int) $request['message_id'] === 101);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
        && (int) $request['message_id'] === 102);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
        && (int) $request['message_id'] === 900);
    Http::assertSentCount(5);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && str_contains($request['text'], 'Yo\'nalishni tanlang:'));
});

test('staff and branch commands preserve the main keyboard and edit the active response', function () {
    Cache::forget('telegram:active-bot-messages:111222333');
    $nextMessageId = 900;
    Http::fake(function ($request) use (&$nextMessageId) {
        if (str_contains($request->url(), 'sendMessage')) {
            return Http::response(['ok' => true, 'result' => ['message_id' => $nextMessageId++]], 200);
        }

        return Http::response(['ok' => true], 200);
    });

    $handler = app(TelegramBotHandler::class);
    $handler->handleUpdate([
        'message' => [
            'message_id' => 100,
            'chat' => ['id' => 111222333],
            'text' => '/start',
        ],
    ]);

    foreach ([
        [101, '👥 Hodimlar'],
        [102, '🏢 Filiallar'],
    ] as [$messageId, $text]) {
        $handler->handleUpdate([
            'message' => [
                'message_id' => $messageId,
                'chat' => ['id' => 111222333],
                'text' => $text,
            ],
        ]);
    }

    foreach ([100, 101, 102] as $messageId) {
        Http::assertSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
            && (int) $request['message_id'] === $messageId);
    }

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'deleteMessage')
        && in_array((int) $request['message_id'], [900, 901], true));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
        && (int) $request['message_id'] === 901
        && str_contains($request['text'], 'Filiallar'));

    expect(Cache::get('telegram:main-menu-message:111222333'))->toBe(900)
        ->and(Cache::get('telegram:active-bot-messages:111222333'))->toBe([901]);

    Http::assertSentCount(6);
});

test('telegram report keeps full service names and escapes dynamic text', function () {
    $category = Category::create([
        'name_uz' => 'Maxsus Premium Kuzov & Salon xizmati uzun nom',
        'name_ru' => 'Premium service',
        'name_crl' => 'Premium service',
        'price' => 100000,
        'is_active' => true,
    ]);

    Order::create([
        'plate_number' => '01R444AA',
        'category_id' => $category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100000,
    ]);

    $today = Carbon::today(config('app.timezone'));
    $blocks = app(TelegramReportService::class)->buildReportBlocks(
        $today->copy()->startOfDay(),
        $today->copy()->endOfDay(),
        $this->region->id
    );

    expect(str_contains($blocks[0], '<b>Maxsus Premium Kuzov &amp; Salon xizmati uzun nom</b>'))->toBeTrue()
        ->and(str_contains($blocks[0], '<pre>'))->toBeFalse();
});

test('telegram report uses the configured report revenue split and rounding', function () {
    config()->set('carwash.washer_share_percent', 40);

    Order::create([
        'plate_number' => '01R555AA',
        'category_id' => $this->category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => 100001,
    ]);

    $today = Carbon::today(config('app.timezone'));
    $block = app(TelegramReportService::class)->buildReportBlocks(
        $today->copy()->startOfDay(),
        $today->copy()->endOfDay(),
        $this->region->id
    )[0];

    expect(str_contains($block, '👷 <b>Hodimlar ulushi (40%):</b> <code>40 000 so\'m</code>'))->toBeTrue()
        ->and(str_contains($block, '📈 <b>Qolgan foyda (60%):</b> <code>60 001 so\'m</code>'))->toBeTrue();
});

test('admin inline calendar validates range then edits the calendar into the report', function () {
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

    // To'g'ri oraliq tanlanganda kalendar shu xabarning ichida hisobotga aylanadi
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

    Http::assertSent(fn ($r) => str_contains($r->url(), 'editMessageText')
        && (int) $r['message_id'] === 800
        && str_contains($r['text'], 'KUNLIK HISOBOT — Yunusobod filiali'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'sendMessage'));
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

test('daily report command sends only to active Telegram-authorized admins', function () {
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
    ]);

    $this->artisan('telegram:send-daily-report')->assertSuccessful();

    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && (string) $r['chat_id'] === '111222333'
        && $r['parse_mode'] === 'HTML'
        && str_contains($r['text'], 'KUNLIK HISOBOT — Yunusobod filiali'));

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && (string) $r['chat_id'] === (string) $inactiveAdmin->chat_id);
});

test('webhook endpoint rejects requests with invalid secret token', function () {
    $response = $this->postJson(route('api.telegram.webhook'), ['update_id' => 1], [
        'X-Telegram-Bot-Api-Secret-Token' => 'wrong_secret',
    ]);

    $response->assertForbidden();
});

test('webhook endpoint rejects requests when the secret is unconfigured or missing', function () {
    config()->set('telegram.webhook_secret', '');
    $this->postJson(route('api.telegram.webhook'), ['update_id' => 2], [
        'X-Telegram-Bot-Api-Secret-Token' => 'some-token',
    ])->assertForbidden();

    config()->set('telegram.webhook_secret', 'test_webhook_secret');
    $this->postJson(route('api.telegram.webhook'), ['update_id' => 3])
        ->assertForbidden();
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

test('a created order is sent to telegram-allowed admins only', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
    ]);

    $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_number' => '01N777NN',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ])->assertRedirect(route('orders.index'));

    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage')
        && (string) $r['chat_id'] === '111222333'
        && str_contains($r['text'], 'Zakaz qabul qilindi')
        && str_contains($r['text'], '01N777NN')
        && str_contains($r['text'], 'Yunusobod filiali')
        && str_contains($r['text'], 'VIP Yuvish')
        && str_contains($r['text'], '100 000 so&#039;m'));
});

test('an order is still saved when telegram is unreachable', function () {
    Http::fake(fn () => throw new RuntimeException('Telegram is down'));

    $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_number' => '01N888NN',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ])->assertRedirect(route('orders.index'));

    expect(Order::sole()->plate_number)->toBe('01N888NN');
});

test('bot answers only the admin who asked, not the other admins', function () {
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 40]], 200),
    ]);

    User::create([
        'name' => 'Second Admin',
        'email' => 'second_admin@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'chat_id' => '555000555',
        'is_active' => true,
        'telegram_allowed' => true,
    ]);

    $handler = app(TelegramBotHandler::class);

    foreach (['/start', '📊 Hisobotlar', '👥 Hodimlar', '🏢 Filiallar'] as $text) {
        $handler->handleUpdate(['message' => ['chat' => ['id' => 111222333], 'text' => $text]]);
    }

    $handler->handleUpdate(['callback_query' => [
        'id' => 'cb_private_report',
        'from' => ['id' => 111222333],
        'data' => 'rep:period:all:0:daily',
        'message' => ['chat' => ['id' => 111222333], 'message_id' => 40],
    ]]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
        && str_contains($request['text'], 'KUNLIK HISOBOT'));
    Http::assertNotSent(fn ($request) => (string) ($request['chat_id'] ?? '') === '555000555');
});
