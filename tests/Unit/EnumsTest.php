<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Region;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('user role enum values and translations are correct', function () {
    expect(UserRole::ADMIN->value)->toBe(1)
        ->and(UserRole::OPERATOR->value)->toBe(2)
        ->and(UserRole::WASHER->value)->toBe(3);

    expect(UserRole::ADMIN->label('uz'))->toBe('Admin')
        ->and(UserRole::ADMIN->label('en'))->toBe('Admin')
        ->and(UserRole::ADMIN->label('ru'))->toBe('Администратор');

    expect(UserRole::OPERATOR->label('uz'))->toBe('Operator')
        ->and(UserRole::OPERATOR->label('en'))->toBe('Operator')
        ->and(UserRole::OPERATOR->label('ru'))->toBe('Оператор');

    expect(UserRole::WASHER->label('uz'))->toBe('Yuvuvchi')
        ->and(UserRole::WASHER->label('en'))->toBe('Washer')
        ->and(UserRole::WASHER->label('ru'))->toBe('Мойщик');

    expect(UserRole::labelFor(1, 'ru'))->toBe('Администратор')
        ->and(UserRole::getLabel(3, 'uz'))->toBe('Yuvuvchi')
        ->and(UserRole::labels('uz')[2])->toBe('Operator');
});

test('database stores integers for user role', function () {
    $region = Region::create(['name' => 'Test Region', 'is_active' => true]);

    $operator = User::create([
        'name' => 'Enum Operator',
        'email' => 'enum_op@example.com',
        'password' => 'password',
        'role' => UserRole::OPERATOR,
        'region_id' => $region->id,
        'is_active' => true,
    ]);

    $washer = User::create([
        'name' => 'Enum Washer',
        'email' => 'enum_wash@example.com',
        'password' => 'password',
        'role' => UserRole::WASHER,
        'region_id' => $region->id,
        'is_active' => true,
    ]);

    $rawUser = DB::table('users')->where('id', $operator->id)->first();

    expect((int) $rawUser->role)->toBe(2);
});
