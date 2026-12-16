<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Region;
use App\Models\User;

beforeEach(function () {
    $this->region = Region::factory()->create(['name' => 'Chilonzor filiali']);
    $this->admin = User::factory()->create([
        'role' => UserRole::ADMIN,
        'region_id' => $this->region->id,
    ]);
});

test('dashboard does not display breadcrumbs', function () {
    $response = $this->actingAs($this->admin)->get('/dashboard');

    $response->assertStatus(200);
    $response->assertDontSee('aria-label="Breadcrumb"', false);
    $response->assertSee('<title>Boshqaruv paneli - ', false);
});
