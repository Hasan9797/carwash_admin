<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Car;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;

beforeEach(function () {
    $this->region = Region::factory()->create();
    $this->otherRegion = Region::factory()->create();
    $this->operator = User::factory()->operator()->create(['region_id' => $this->region->id]);
    $this->admin = User::factory()->admin()->create();

    foreach ([[$this->region, 10000], [$this->otherRegion, 20000]] as [$region, $price]) {
        Order::factory()->create(['region_id' => $region->id, 'price' => $price, 'status' => OrderStatus::DONE, 'finished_at' => now()]);
    }
});

test('dashboard totals cover only the operator region, and everything for admin', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertViewHas('stats', fn (array $stats) => $stats['total_amount_done'] === 30000.0);

    $this->actingAs($this->operator)->get(route('dashboard'))
        ->assertViewHas('stats', fn (array $stats) => $stats['total_amount_done'] === 10000.0 && $stats['total_orders_count'] === 1);
});

test('operator cannot widen a report to another region', function (string $route) {
    $this->actingAs($this->operator)->get(route($route, ['region_id' => $this->otherRegion->id]))
        ->assertOk()
        ->assertViewHas('data', fn ($data) => (float) $data->sum('total_amount') === 10000.0);
})->with(['reports.category', 'reports.washer']);

test('region and operator reports are closed to operators', function (string $route) {
    $this->actingAs($this->operator)->get(route($route))->assertForbidden();
    $this->actingAs($this->admin)->get(route($route))->assertOk();
})->with(['reports.region', 'reports.region.export', 'reports.operator', 'reports.operator.export']);

test('report tabs for region and operators are shown only to admin', function () {
    $this->actingAs($this->operator)->get(route('reports.category'))
        ->assertSee(route('reports.washer'))
        ->assertDontSee(route('reports.region'))
        ->assertDontSee(route('reports.operator'));

    $this->actingAs($this->admin)->get(route('reports.category'))
        ->assertSee(route('reports.region'))
        ->assertSee(route('reports.operator'));
});

test('operator without a region sees no report data', function () {
    $operator = User::factory()->operator()->create(['region_id' => null]);

    $this->actingAs($operator)->get(route('reports.category'))
        ->assertViewHas('data', fn ($data) => $data->isEmpty());
});

test('operator cannot see cars of another region', function () {
    $car = Car::factory()->create(['plate_number' => '01X999XX', 'region_id' => $this->otherRegion->id]);

    $this->actingAs($this->operator)->get(route('cars.index'))->assertOk()->assertDontSee('01X999XX');
    $this->actingAs($this->operator)->get(route('cars.show', $car))->assertNotFound();
    $this->actingAs($this->admin)->get(route('cars.show', $car))->assertOk();
});

test('order rejects a washer from another region or an inactive one', function (array $attributes) {
    $washer = User::factory()->washer()->create(array_merge(['region_id' => $this->region->id], $attributes === [] ? ['region_id' => $this->otherRegion->id] : $attributes));

    $this->actingAs($this->operator)->post(route('orders.store'), [
        'plate_number' => '01A777AA',
        'category_id' => Category::factory()->create()->id,
        'washer_id' => $washer->id,
    ])->assertSessionHasErrors(['washer_id']);
})->with([
    'other region' => [[]],
    'inactive' => [['is_active' => false]],
]);

test('admin cannot create an order', function () {
    $this->actingAs($this->admin)->post(route('orders.store'), ['plate_number' => '01A777AA'])->assertForbidden();
});

test('camera ip must be unique across regions', function () {
    $this->region->update(['camera_ip' => '10.0.0.5']);

    $this->actingAs($this->admin)->put(route('regions.update', $this->otherRegion), ['name_uz' => 'Boshqa', 'camera_ip' => '10.0.0.5'])
        ->assertSessionHasErrors(['camera_ip']);

    $this->actingAs($this->admin)->put(route('regions.update', $this->region), ['name_uz' => 'Shu', 'camera_ip' => '10.0.0.5'])
        ->assertSessionHasNoErrors();
});
