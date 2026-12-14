<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Car;
use App\Models\Order;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
});

test('plate search is uppercased and stripped of spaces on the orders page', function () {
    Order::factory()->create(['plate_number' => 'A01D345FR']);
    Order::factory()->create(['plate_number' => '10Z999ZZ']);

    $this->actingAs($this->admin)->get(route('orders.index', ['search' => '  a01 d345fr  ']))
        ->assertOk()
        ->assertSee('value="A01D345FR"', false)
        ->assertViewHas('orders', fn ($orders) => $orders->pluck('plate_number')->all() === ['A01D345FR']);
});

test('plate search is uppercased and stripped of spaces on the cars page', function () {
    Car::factory()->create(['plate_number' => 'A01D345FR']);
    Car::factory()->create(['plate_number' => '10Z999ZZ']);

    $this->actingAs($this->admin)->get(route('cars.index', ['search' => '  a01 d345fr  ']))
        ->assertOk()
        ->assertSee('value="A01D345FR"', false)
        ->assertViewHas('cars', fn ($cars) => $cars->pluck('plate_number')->all() === ['A01D345FR']);
});

test('pagination links keep the normalized plate', function (string $route, string $model) {
    $model::factory()->count(16)->create(['plate_number' => 'A01D345FR']);

    $this->actingAs($this->admin)->get(route($route, ['search' => ' a01d ']))
        ->assertOk()
        ->assertSee('search=A01D&amp;page=2', false);
})->with([
    'orders' => ['orders.index', Order::class],
    'cars' => ['cars.index', Car::class],
]);

test('search given as an array is ignored', function (string $route) {
    $this->actingAs($this->admin)->get(route($route, ['search' => ['x']]))->assertOk();
})->with(['orders.index', 'cars.index']);
