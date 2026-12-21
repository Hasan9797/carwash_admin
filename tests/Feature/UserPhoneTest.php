<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Region;
use App\Models\User;

test('stores and displays formatted phone input as a normalized number', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Phone Format Washer',
        'role' => UserRole::WASHER->value,
        'region_id' => Region::factory()->create()->id,
        'phone' => '+998 90 123-45-67',
    ])->assertRedirect(route('users.index'));

    $washer = User::query()->where('name', 'Phone Format Washer')->firstOrFail();

    expect($washer->phone)->toBe('998901234567');
    $this->assertDatabaseHas('users', [
        'id' => $washer->id,
        'phone' => '998901234567',
    ]);

    $this->actingAs($admin)->get(route('users.index'))
        ->assertOk()
        ->assertSee('+998901234567');
});

test('normalizes local phone numbers when updating a user', function () {
    $admin = User::factory()->admin()->create();
    $washer = User::factory()->washer()->create([
        'phone' => '998901234567',
    ]);

    $this->actingAs($admin)->put(route('users.update', $washer), [
        'name' => $washer->name,
        'role' => UserRole::WASHER->value,
        'region_id' => Region::factory()->create()->id,
        'phone' => '999893328',
    ])->assertRedirect(route('users.index'));

    expect($washer->fresh()->phone)->toBe('998999893328');
    $this->assertDatabaseHas('users', [
        'id' => $washer->id,
        'phone' => '998999893328',
    ]);
});

test('rejects duplicate phone numbers after normalizing different input formats', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->washer()->create(['phone' => '998901234567']);

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Duplicate Phone Washer',
        'role' => UserRole::WASHER->value,
        'region_id' => Region::factory()->create()->id,
        'phone' => '901234567',
    ])->assertSessionHasErrors(['phone']);

    $this->assertDatabaseMissing('users', ['name' => 'Duplicate Phone Washer']);
});

test('rejects invalid non-empty phone numbers', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('users.store'), [
        'name' => 'Invalid Phone Washer',
        'role' => UserRole::WASHER->value,
        'region_id' => Region::factory()->create()->id,
        'phone' => '+1 (555) 123-4567',
    ])->assertSessionHasErrors(['phone']);

    $this->assertDatabaseMissing('users', ['name' => 'Invalid Phone Washer']);
});

test('finds users by full and partial normalized phone numbers', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->washer()->create([
        'name' => 'Phone Search Match',
        'phone' => '998901234567',
    ]);
    User::factory()->washer()->create([
        'name' => 'Phone Search Other',
        'phone' => '998991234567',
    ]);

    $this->actingAs($admin)
        ->get(route('users.index', ['search' => '+998 90 123-45-67']))
        ->assertOk()
        ->assertSee('Phone Search Match')
        ->assertDontSee('Phone Search Other');

    $this->actingAs($admin)
        ->get(route('users.index', ['search' => '90123']))
        ->assertOk()
        ->assertSee('Phone Search Match')
        ->assertDontSee('Phone Search Other');
});
