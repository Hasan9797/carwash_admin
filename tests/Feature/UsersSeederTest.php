<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\UsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('seeds a single admin and stays idempotent', function () {
    $this->seed(UsersSeeder::class);
    $this->seed(UsersSeeder::class);

    $admin = User::sole();

    expect($admin->email)->toBe('admin@example.com')
        ->and($admin->isAdmin())->toBeTrue()
        ->and(Hash::check('password', $admin->password))->toBeTrue();
});
