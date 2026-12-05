<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Car;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;

beforeEach(function () {
    $this->region = Region::factory()->create(['name_uz' => 'Yunusobod filiali']);
    $this->operator = User::factory()->operator()->create(['region_id' => $this->region->id]);
    $this->washer = User::factory()->washer()->create(['region_id' => $this->region->id]);
    $this->category = Category::factory()->create(['price' => 60000]);
});

test('manual order creation automatically links matching unordered camera car and updates cars and orders/create', function () {
    $car = Car::factory()->create([
        'plate_number' => '10T100TT',
        'detected_at' => now(),
    ]);

    // Avvaliga /cars da zakaz berilmagan bo'lib chiqadi va /orders/create da ko'rinadi
    $this->actingAs($this->operator)->get(route('cars.index'))
        ->assertOk()
        ->assertSee('10T100TT')
        ->assertSee('Zakaz berilmagan')
        ->assertSee(route('orders.create', ['car_id' => $car->id]), false);

    $this->actingAs($this->operator)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('10T100TT');

    // Operator raqamni qo'lda kiritib zakaz ochadi (bo'shliq va kichik harflar bilan ham)
    $response = $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '10 t 100 tt',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ]);

    $response->assertRedirect(route('orders.index'));

    $order = Order::query()->where('plate_number', '10T100TT')->first();
    expect($order)->not->toBeNull()
        ->and($order->car_id)->toBe($car->id);

    // /cars da endi "Zakaz berilmagan" va "Zakaz ochish" tugmasi chiqmaydi, zakaz holati ko'rinadi
    $this->actingAs($this->operator)->get(route('cars.index'))
        ->assertOk()
        ->assertDontSee('Zakaz berilmagan')
        ->assertDontSee(route('orders.create', ['car_id' => $car->id]), false)
        ->assertSee("#{$order->id}: Yangi");

    // /orders/create dagi "Kameradan o'tgan mashinalar" ro'yxatidan ham yo'qoladi
    $this->actingAs($this->operator)->get(route('orders.create'))
        ->assertOk()
        ->assertDontSee('10T100TT');
});

test('duplicate active order cannot be created via camera or manual entry for same car or plate', function () {
    $car = Car::factory()->create([
        'plate_number' => '01Z555ZZ',
        'detected_at' => now(),
    ]);

    // 1-zakaz qo'lda yaratiladi
    $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '01Z555ZZ',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ])->assertRedirect(route('orders.index'));

    expect(Order::query()->where('plate_number', '01Z555ZZ')->count())->toBe(1);

    // 2-marta kamera orqali shu car_id bilan urinish rad etiladi
    $this->actingAs($this->operator)->from(route('orders.create'))->post(route('orders.store'), [
        'plate_mode' => 'camera',
        'car_id' => $car->id,
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ])->assertSessionHasErrors(['car_id']);

    // 2-marta qo'lda urinish ham rad etiladi
    $this->actingAs($this->operator)->from(route('orders.create'))->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '01 z 555 zz',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ])->assertSessionHasErrors(['plate_number']);

    expect(Order::query()->where('plate_number', '01Z555ZZ')->count())->toBe(1);
});

test('new order can be created manually after previous order is done or cancelled', function () {
    $car = Car::factory()->create([
        'plate_number' => '01M123MM',
        'detected_at' => now()->subHour(),
    ]);

    $doneOrder = Order::factory()->create([
        'car_id' => $car->id,
        'plate_number' => '01M123MM',
        'region_id' => $this->region->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'category_id' => $this->category->id,
        'status' => OrderStatus::DONE,
    ]);

    // Oldingi zakaz yakunlangani uchun yangi kelgan mashinaga qo'lda zakaz ochish mumkin (eski car_id ga ulanmaydi)
    $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '01M123MM',
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ])->assertRedirect(route('orders.index'));

    $orders = Order::query()->where('plate_number', '01M123MM')->orderBy('id')->get();
    expect($orders)->toHaveCount(2)
        ->and($orders[0]->id)->toBe($doneOrder->id)
        ->and($orders[1]->car_id)->toBeNull();
});
