<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use Carbon\Carbon;

beforeEach(function () {
    $this->region1 = Region::factory()->create(['name_uz' => 'Yunusobod filiali']);
    $this->region2 = Region::factory()->create(['name_uz' => 'Chilonzor filiali']);

    $this->admin = User::factory()->admin()->create(['region_id' => $this->region1->id]);
    $this->operator1 = User::factory()->operator()->create(['region_id' => $this->region1->id]);
    $this->operator2 = User::factory()->operator()->create(['region_id' => $this->region2->id]);

    $this->washer1 = User::factory()->washer()->create(['name' => 'Yuvuvchi Bir', 'region_id' => $this->region1->id]);
    $this->washer2 = User::factory()->washer()->create(['name' => 'Yuvuvchi Ikki', 'region_id' => $this->region2->id]);

    $this->catVip = Category::factory()->create(['name_uz' => 'VIP Yuvish', 'price' => 120000]);
    $this->catStd = Category::factory()->create(['name_uz' => 'Standart', 'price' => 45000]);
});

test('admin sees region select and date range picker on orders page and can filter by region_id', function () {
    Order::factory()->create([
        'plate_number' => '01A111AA',
        'region_id' => $this->region1->id,
        'operator_id' => $this->operator1->id,
        'washer_id' => $this->washer1->id,
        'category_id' => $this->catVip->id,
        'status' => OrderStatus::NEW,
    ]);

    Order::factory()->create([
        'plate_number' => '01B222BB',
        'region_id' => $this->region2->id,
        'operator_id' => $this->operator2->id,
        'washer_id' => $this->washer2->id,
        'category_id' => $this->catStd->id,
        'status' => OrderStatus::DONE,
    ]);

    $response = $this->actingAs($this->admin)->get(route('orders.index', [
        'region_id' => $this->region1->id,
    ]));

    $response->assertOk()
        ->assertSee('name="region_id"', false)
        ->assertSee('Barcha filiallar')
        ->assertSee('data-date-range-picker', false)
        ->assertSee('placeholder="Sanani tanlang"', false)
        ->assertSee('01A111AA')
        ->assertDontSee('01B222BB')
        ->assertSee('<option value="'.$this->region1->id.'" selected>', false);
});

test('orders page filters by date range and single date and combines filters with pagination query string', function () {
    $today = Carbon::today()->toDateString();
    $yesterday = Carbon::yesterday()->toDateString();
    $threeDaysAgo = Carbon::today()->subDays(3)->toDateString();

    // Kechagi zakaz (region 1) — birinchi yaratiladi (eng kichik ID -> 2-sahifaga tushadi)
    Order::factory()->create([
        'plate_number' => '01Y888YY',
        'region_id' => $this->region1->id,
        'operator_id' => $this->operator1->id,
        'washer_id' => $this->washer1->id,
        'category_id' => $this->catStd->id,
        'status' => OrderStatus::DONE,
        'created_at' => Carbon::yesterday()->setHour(14),
    ]);

    // Bugungi zakazlar (16 ta region1 da pagination uchun)
    for ($i = 1; $i <= 16; $i++) {
        Order::factory()->create([
            'plate_number' => '01T'.sprintf('%03d', $i).'AA',
            'region_id' => $this->region1->id,
            'operator_id' => $this->operator1->id,
            'washer_id' => $this->washer1->id,
            'category_id' => $this->catVip->id,
            'status' => OrderStatus::DONE,
            'created_at' => Carbon::today()->setHour(10)->setMinute($i),
        ]);
    }

    // 3 kun oldingi zakaz (region 2)
    Order::factory()->create([
        'plate_number' => '01O999OO',
        'region_id' => $this->region2->id,
        'operator_id' => $this->operator2->id,
        'washer_id' => $this->washer2->id,
        'category_id' => $this->catVip->id,
        'status' => OrderStatus::NEW,
        'created_at' => Carbon::today()->subDays(3)->setHour(12),
    ]);

    // 1. Bitta sana (kechagi kun) bo'yicha qidirish
    $singleDay = $this->actingAs($this->admin)->get(route('orders.index', [
        'date_from' => $yesterday,
        'date_to' => $yesterday,
    ]));
    $singleDay->assertOk()
        ->assertSee('01Y888YY')
        ->assertDontSee('01T001AA')
        ->assertDontSee('01O999OO')
        ->assertSee('data-from="'.$yesterday.'"', false)
        ->assertSee('data-to="'.$yesterday.'"', false);

    // 2. Sana oralig'i + region_id + status kombinatsiyasi va pagination query string saqlanishi
    $combo = $this->actingAs($this->admin)->get(route('orders.index', [
        'region_id' => $this->region1->id,
        'status' => OrderStatus::DONE->value,
        'date_from' => $threeDaysAgo,
        'date_to' => $today,
    ]));
    $combo->assertOk()
        ->assertSee('01T016AA')
        ->assertDontSee('01O999OO')
        ->assertSee('region_id='.$this->region1->id, false)
        ->assertSee('date_from='.$threeDaysAgo, false)
        ->assertSee('date_to='.$today, false)
        ->assertSee('page=2', false);

    // 3. 2-sahifaga o'tganda filtr saqlanadi
    $page2 = $this->actingAs($this->admin)->get(route('orders.index', [
        'region_id' => $this->region1->id,
        'status' => OrderStatus::DONE->value,
        'date_from' => $threeDaysAgo,
        'date_to' => $today,
        'page' => 2,
    ]));
    $page2->assertOk()
        ->assertSee('01Y888YY')
        ->assertDontSee('01O999OO');
});

test('operator does not see region filter dropdown and stays restricted to own region', function () {
    Order::factory()->create([
        'plate_number' => '01OP111A',
        'region_id' => $this->region1->id,
        'operator_id' => $this->operator1->id,
        'washer_id' => $this->washer1->id,
        'category_id' => $this->catVip->id,
    ]);

    Order::factory()->create([
        'plate_number' => '01OP222B',
        'region_id' => $this->region2->id,
        'operator_id' => $this->operator2->id,
        'washer_id' => $this->washer2->id,
        'category_id' => $this->catVip->id,
    ]);

    $response = $this->actingAs($this->operator1)->get(route('orders.index', [
        'region_id' => $this->region2->id,
    ]));

    $response->assertOk()
        ->assertDontSee('name="region_id"', false)
        ->assertSee('01OP111A')
        ->assertDontSee('01OP222B');
});

test('all report pages render reusable date range picker component', function () {
    $today = Carbon::today()->toDateString();

    foreach (['reports.category', 'reports.region', 'reports.operator', 'reports.washer'] as $routeName) {
        $this->actingAs($this->admin)
            ->get(route($routeName))
            ->assertOk()
            ->assertSee('data-date-range-picker', false)
            ->assertSee('name="date_from"', false)
            ->assertSee('name="date_to"', false)
            ->assertSee('data-from="'.$today.'"', false)
            ->assertSee('data-to="'.$today.'"', false);
    }
});
