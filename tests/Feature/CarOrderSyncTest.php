<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Car;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;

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

test('ordering a camera plate writes the car and hides the plate from the list', function () {
    $this->travelTo(now()->setTime(10, 0));
    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA', 'camera_id' => 'CAM-1'])->assertCreated();
    $this->actingAs($this->operator)->getJson(route('orders.pending-cars'))
        ->assertExactJson([['plate_number' => '01A777AA', 'camera_id' => 'CAM-1', 'time' => '10:00']]);

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01 a 777 aa'))
        ->assertRedirect(route('orders.index'));

    $car = Car::sole();
    expect($car->order_id)->toBe(Order::sole()->id)
        ->and($car->camera_id)->toBe('CAM-1');
    $this->actingAs($this->operator)->getJson(route('orders.pending-cars'))->assertExactJson([]);
});

test('camera ignores an ordered plate until the configured minutes pass', function () {
    config(['services.camera.ordered_ttl_minutes' => 40]);
    $this->travelTo(now()->setTime(10, 0));
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01A777AA'));
    Order::sole()->update(['status' => OrderStatus::DONE]);

    $this->travel(39)->minutes();
    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertOk();

    $this->travel(2)->minutes();
    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertCreated();
});

test('plate with an unfinished order is not offered again', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01A777AA'));
    $this->travel(41)->minutes();
    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertCreated();

    $this->actingAs($this->operator)->getJson(route('orders.pending-cars'))->assertExactJson([]);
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

test('unstarted order from today blocks a new one with a message to fix it first', function () {
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'));

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'))
        ->assertSessionHasErrors([
            'plate_number' => __('orders.plate_has_unstarted_order', ['plate' => '01M123MM', 'id' => Order::sole()->id]),
        ]);
});

test('only an unfinished order in progress blocks a new one after its day', function (OrderStatus $status, int $expectedOrders) {
    $this->travelTo(now()->subDay()->setTime(23, 0));
    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'));
    Order::sole()->update(['status' => $status]);
    $this->travelBack();

    $this->actingAs($this->operator)->post(route('orders.store'), ($this->payload)('01M123MM'));

    expect(Order::count())->toBe($expectedOrders);
})->with([
    'not started' => [OrderStatus::NEW, 2],
    'in progress' => [OrderStatus::IN_PROGRESS, 1],
]);

test('operator sees only today cars while admin sees all', function () {
    $old = Car::factory()->create(['plate_number' => '01P111PP', 'region_id' => $this->region->id, 'detected_at' => today()->subMinute()]);
    Car::factory()->create(['plate_number' => '01T222TT', 'region_id' => $this->region->id, 'detected_at' => today()]);

    $this->actingAs($this->operator)->get(route('cars.index'))->assertSee('01T222TT')->assertDontSee('01P111PP');
    $this->actingAs($this->operator)->get(route('cars.show', $old))->assertNotFound();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('cars.index'))->assertSee('01P111PP');
    $this->actingAs($admin)->get(route('cars.show', $old))->assertOk();
});
