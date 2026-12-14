<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Car;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->region = Region::factory()->create(['camera_ip' => '127.0.0.1']);
    $this->operator = User::factory()->operator()->create(['region_id' => $this->region->id]);
    $this->washer = User::factory()->washer()->create(['region_id' => $this->region->id]);
    $this->category = Category::factory()->create(['price' => 60000]);
    $this->payload = fn (string $plate): array => [
        'plate_number' => $plate,
        'category_id' => $this->category->id,
        'washer_id' => $this->washer->id,
    ];
});

test('order creation links the unordered camera car instead of adding a duplicate', function () {
    $car = Car::factory()->create(['plate_number' => '10T100TT', 'region_id' => $this->region->id, 'detected_at' => now()]);

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('10 t 100 tt'))
        ->assertRedirect(route('orders.index'));

    $order = Order::sole();
    expect($order->plate_number)->toBe('10T100TT')
        ->and(Car::count())->toBe(1)
        ->and($car->refresh()->order_id)->toBe($order->id);

    $this->actingAs($this->operator)->get(route('cars.index'))->assertOk()->assertSee("#{$order->id}: Yangi");
    $this->actingAs($this->operator)->get(route('orders.create'))->assertOk()->assertDontSee('10T100TT');
});

test('order creation writes the car when the plate is still only in cache', function () {
    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertCreated();

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01A777AA'))
        ->assertRedirect(route('orders.index'));
    $this->artisan('cars:flush-pending');

    expect(Car::sole()->order_id)->toBe(Order::sole()->id);
    expect(Cache::store('camera')->get('pending_cars'))->toBeNull();
});

test('manually entered plate creates a car linked to the order', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01z555zz'));

    $car = Car::sole();
    expect($car->plate_number)->toBe('01Z555ZZ')
        ->and($car->order_id)->toBe(Order::sole()->id)
        ->and($car->region_id)->toBe($this->region->id);
});

test('second active order for the same plate is rejected', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01Z555ZZ'));

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01 z 555 zz'))
        ->assertSessionHasErrors(['plate_number']);

    expect(Order::count())->toBe(1)->and(Car::count())->toBe(1);
});

test('new order for a plate is allowed after the previous one is done', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'));
    Order::sole()->update(['status' => OrderStatus::DONE]);

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'))
        ->assertSessionHasNoErrors();

    expect(Order::count())->toBe(2)->and(Car::count())->toBe(2);
});

test('deleting a car leaves the order and its plate number', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'));

    Car::sole()->delete();

    expect(Order::sole()->plate_number)->toBe('01M123MM');
});

test('plate with symbols is rejected on order creation', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01-A777AA'))
        ->assertSessionHasErrors(['plate_number']);

    expect(Order::count())->toBe(0);
});
