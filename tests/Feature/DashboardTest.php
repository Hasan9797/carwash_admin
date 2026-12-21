<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

test('guest cannot access dashboard', function () {
    $response = $this->get('/dashboard');
    $response->assertRedirect('/login');
});

test('authenticated admin can view dashboard with accurate statistics', function () {
    $region = Region::factory()->create();
    $admin = User::factory()->admin()->create(['region_id' => $region->id]);
    $operator = User::factory()->operator()->create(['region_id' => $region->id]);
    $washer = User::factory()->washer()->create(['region_id' => $region->id]);
    $category = Category::factory()->create(['price' => 50000.00]);

    // Bugun 00:00 dan 23:59 gacha bajarilgan 2 ta zakaz
    Order::factory()->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $category->id,
        'price' => 50000.00,
        'created_at' => Carbon::today()->startOfDay()->addSecond(),
    ]);

    Order::factory()->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $category->id,
        'price' => 50000.00,
        'created_at' => Carbon::today()->endOfDay()->subMinute(),
    ]);

    // Kecha bajarilgan 1 ta zakaz (bugungi dashboard hisobotiga kirmasligi kerak)
    Order::factory()->create([
        'region_id' => $region->id,
        'operator_id' => $operator->id,
        'washer_id' => $washer->id,
        'category_id' => $category->id,
        'price' => 70000.00,
        'created_at' => Carbon::yesterday()->setHour(23)->setMinute(50),
    ]);

    $response = $this->actingAs($admin)->get('/dashboard');

    $response->assertStatus(200)
        ->assertSee('Boshqaruv paneli')
        ->assertSee('Bugun yuvilgan mashinalar')
        ->assertSee('Yuvuvchilar soni')
        ->assertDontSee('Adminlar soni')
        ->assertSee('Hodimlar ulushi (40%)')
        ->assertSee('Qolgan foyda (60%)')
        ->assertSee('2 ta') // bugun 2 ta
        ->assertSee('100 000 so&#039;m', false) // faqat bugungi 50k*2 = 100k
        ->assertSee('40 000 so&#039;m', false) // 100k * 40% = 40k
        ->assertSee('60 000 so&#039;m', false);

    // Keshda faqat bugungi statistika saqlanganligini tekshiramiz
    expect(Cache::has(DashboardService::CACHE_KEY_STATS))->toBeTrue();
    $cached = Cache::get(DashboardService::CACHE_KEY_STATS);
    expect($cached['today_washed_count'])->toBe(2)
        ->and($cached['washers_count'])->toBe(1)
        ->and($cached)->not->toHaveKey('admins_count')
        ->and($cached['washer_share_percent'])->toBe(40)
        ->and((float) $cached['washers_share'])->toBe(40000.0)
        ->and((float) $cached['owner_profit'])->toBe(60000.0);
    expect((float) $cached['total_amount_done'])->toBe(100000.00);
});
