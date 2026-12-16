<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\User;

test('in progress order is completed once its category duration has passed', function (int $duration, int $minutesAgo, OrderStatus $expected) {
    $order = Order::factory()->create([
        'category_id' => Category::factory()->create(['order_end_date' => $duration]),
        'status' => OrderStatus::IN_PROGRESS,
        'started_at' => now()->subMinutes($minutesAgo),
        'finished_at' => null,
    ]);

    $this->artisan('orders:complete-expired')->assertSuccessful();

    expect($order->refresh()->status)->toBe($expected)
        ->and($order->finished_at !== null)->toBe($expected === OrderStatus::DONE);
})->with([
    'duration passed' => [40, 41, OrderStatus::DONE],
    'still washing' => [40, 39, OrderStatus::IN_PROGRESS],
    'longer category' => [90, 60, OrderStatus::IN_PROGRESS],
]);

test('order that has not been started is left alone', function () {
    $order = Order::factory()->create([
        'category_id' => Category::factory()->create(['order_end_date' => 40]),
        'status' => OrderStatus::NEW,
        'started_at' => null,
        'created_at' => now()->subHours(3),
    ]);

    $this->artisan('orders:complete-expired')->assertSuccessful();

    expect($order->refresh()->status)->toBe(OrderStatus::NEW);
});

test('category saved without a duration gets the default one', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('categories.store'), ['name_uz' => 'Ekspress', 'price' => 30000, 'order_end_date' => ''])
        ->assertRedirect(route('categories.index'));

    expect(Category::sole()->order_end_date)->toBe(Category::DEFAULT_DURATION_MINUTES);
});
