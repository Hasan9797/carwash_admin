<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;

test('report by category calculates group totals at database level', function () {
    $region = Region::factory()->create();
    $admin = User::factory()->admin()->create(['region_id' => $region->id]);
    $operator = User::factory()->operator()->create(['region_id' => $region->id]);
    $washer = User::factory()->washer()->create(['region_id' => $region->id]);

    $catVip = Category::factory()->create(['name' => 'VIP', 'price' => 100000]);
    $catStandard = Category::factory()->create(['name' => 'Standard', 'price' => 50000]);

    // 2 ta VIP zakaz (DONE)
    Order::factory()->count(2)->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $catVip->id,
        'price' => 100000,
        'status' => OrderStatus::DONE,
    ]);

    // 1 ta Standard zakaz (DONE)
    Order::factory()->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $catStandard->id,
        'price' => 50000,
        'status' => OrderStatus::DONE,
    ]);

    // 1 ta NEW zakaz (hisobotga kirmasligi kerak)
    Order::factory()->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $catVip->id,
        'price' => 100000,
        'status' => OrderStatus::NEW,
    ]);

    $response = $this->actingAs($admin)->get('/reports/category');

    $response->assertStatus(200)
        ->assertSee('VIP')
        ->assertSee('Standard')
        ->assertSee('250 000 so&#039;m', false); // 100k*2 + 50k = 250k
});

test('report by region executes properly and groups without sql json errors', function () {
    $region = Region::factory()->create(['name_uz' => 'Yunusobod markazi']);
    $admin = User::factory()->admin()->create(['region_id' => $region->id]);
    $operator = User::factory()->operator()->create(['region_id' => $region->id]);
    $washer = User::factory()->washer()->create(['region_id' => $region->id]);
    $cat = Category::factory()->create(['price' => 80000]);

    Order::factory()->count(2)->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $cat->id,
        'price' => 80000,
        'status' => OrderStatus::DONE,
    ]);

    $response = $this->actingAs($admin)->get('/reports/region');

    $response->assertStatus(200)
        ->assertSee('Yunusobod markazi')
        ->assertSee('160 000 so&#039;m', false);

    $exportResponse = $this->actingAs($admin)->get('/reports/region/export');
    $exportResponse->assertStatus(200)
        ->assertHeader('content-disposition');
});

test('report by operator and washer execute without sql grouping errors', function () {
    $region = Region::factory()->create(['name_uz' => 'Chilonzor markazi']);
    $admin = User::factory()->admin()->create(['region_id' => $region->id]);
    $operator = User::factory()->operator()->create(['name' => 'Akmal Operator', 'region_id' => $region->id]);
    $washer = User::factory()->washer()->create(['name' => 'Bobur Yuvuvchi', 'region_id' => $region->id]);
    $cat = Category::factory()->create(['price' => 45000]);

    Order::factory()->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $cat->id,
        'price' => 45000,
        'status' => OrderStatus::DONE,
    ]);

    $this->actingAs($admin)->get('/reports/operator')
        ->assertStatus(200)
        ->assertSee('Akmal Operator')
        ->assertSee('Chilonzor markazi');

    $this->actingAs($admin)->get('/reports/washer')
        ->assertStatus(200)
        ->assertSee('Bobur Yuvuvchi')
        ->assertSee('Chilonzor markazi');
});

test('report excel export returns a downloadable spreadsheet', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/reports/category/export');

    $response->assertStatus(200)
        ->assertHeader('content-disposition');
});

test('report category defaults to today 00:00 to 23:59 when dates are omitted or empty and filters by region_id', function () {
    $region1 = Region::factory()->create(['name_uz' => 'Yunusobod filiali']);
    $region2 = Region::factory()->create(['name_uz' => 'Chilonzor filiali']);
    $admin = User::factory()->admin()->create(['region_id' => $region1->id]);
    $operator = User::factory()->operator()->create(['region_id' => $region1->id]);
    $washer = User::factory()->washer()->create(['region_id' => $region1->id]);

    $catTodayR1 = Category::factory()->create(['name' => 'Bugungi R1', 'price' => 50000]);
    $catTodayR2 = Category::factory()->create(['name' => 'Bugungi R2', 'price' => 70000]);
    $catYesterdayR1 = Category::factory()->create(['name' => 'Kechagi R1', 'price' => 90000]);

    // Bugun 00:00:01 (region 1)
    Order::factory()->create([
        'region_id' => $region1->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $catTodayR1->id,
        'price' => 50000,
        'status' => OrderStatus::DONE,
        'created_at' => Carbon::today()->startOfDay()->addSecond(),
    ]);

    // Bugun 23:59:00 (region 2)
    Order::factory()->create([
        'region_id' => $region2->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $catTodayR2->id,
        'price' => 70000,
        'status' => OrderStatus::DONE,
        'created_at' => Carbon::today()->endOfDay()->subMinute(),
    ]);

    // Kecha 23:50:00 (region 1) -> default bugungi hisobotga tushmasligi kerak
    Order::factory()->create([
        'region_id' => $region1->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $catYesterdayR1->id,
        'price' => 90000,
        'status' => OrderStatus::DONE,
        'created_at' => Carbon::yesterday()->setHour(23)->setMinute(50),
    ]);

    $today = Carbon::today()->toDateString();

    // 1. Default holatda (sanasiz) faqat bugungilarni oladi (50k + 70k = 120k), kechagini emas
    $responseDefault = $this->actingAs($admin)->get('/reports/category');
    $responseDefault->assertStatus(200)
        ->assertSee('Bugungi R1')
        ->assertSee('Bugungi R2')
        ->assertDontSee('Kechagi R1')
        ->assertSee('120 000 so&#039;m', false)
        ->assertSee('value="'.$today.'"', false);

    // 2. Bo'sh date_from=&date_to=&region_id=... bilan filter qilinganda faqat tanlangan filialning bugungi zakaslarini oladi
    $responseRegion1 = $this->actingAs($admin)->get('/reports/category?date_from=&date_to=&region_id='.$region1->id);
    $responseRegion1->assertStatus(200)
        ->assertSee('Bugungi R1')
        ->assertDontSee('Bugungi R2')
        ->assertDontSee('Kechagi R1')
        ->assertSee('50 000 so&#039;m', false);

    // 3. Kecha kunini ham qamrab oluvchi sana berilganda kechagi zakas ham chiqadi
    $yesterday = Carbon::yesterday()->toDateString();
    $responseWithYesterday = $this->actingAs($admin)->get("/reports/category?date_from={$yesterday}&date_to={$today}&region_id={$region1->id}");
    $responseWithYesterday->assertStatus(200)
        ->assertSee('Bugungi R1')
        ->assertSee('Kechagi R1')
        ->assertSee('140 000 so&#039;m', false);
});

test('database seeder does not duplicate regions or categories when run twice', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Region::count())->toBe(3)
        ->and(Category::count())->toBe(4)
        ->and(User::query()->where('email', 'admin@example.com')->firstOrFail()->telegram_allowed)->toBeTrue();
});

test('database seeder enables Telegram access for an existing seeded admin', function () {
    $admin = User::factory()->admin()->create([
        'email' => 'admin@example.com',
        'telegram_allowed' => false,
    ]);

    $this->seed(DatabaseSeeder::class);

    expect($admin->fresh()->telegram_allowed)->toBeTrue();
});

test('report category displays revenue split card matching filtered revenue while keeping average check in table', function () {
    $region1 = Region::factory()->create(['name_uz' => 'Filial 1']);
    $region2 = Region::factory()->create(['name_uz' => 'Filial 2']);
    $admin = User::factory()->admin()->create(['region_id' => $region1->id]);
    $operator = User::factory()->operator()->create(['region_id' => $region1->id]);
    $washer = User::factory()->washer()->create(['region_id' => $region1->id]);
    $cat = Category::factory()->create(['name' => 'Kompleks', 'price' => 325000]);

    // Region 1: 2 x 325 000 = 650 000
    Order::factory()->count(2)->create([
        'region_id' => $region1->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $cat->id,
        'price' => 325000,
        'status' => OrderStatus::DONE,
    ]);

    // Region 2: 1 x 200 000
    Order::factory()->create([
        'region_id' => $region2->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $cat->id,
        'price' => 200000,
        'status' => OrderStatus::DONE,
    ]);

    // Umumiy: 850 000 -> 425 000 / 425 000
    $this->actingAs($admin)->get('/reports/category')
        ->assertOk()
        ->assertSee('Hodimlar ulushi (50%)')
        ->assertSee('Qolgan foyda')
        ->assertSee('850 000 so&#039;m', false)
        ->assertSee('425 000 so&#039;m', false)
        ->assertSee('O&#039;rtacha chek', false); // jadval ustunida qoladi

    // Filial 1 filtri: 650 000 -> 325 000 / 325 000
    $this->actingAs($admin)->get('/reports/category?region_id='.$region1->id)
        ->assertOk()
        ->assertSee('650 000 so&#039;m', false)
        ->assertSee('325 000 so&#039;m', false);
});
