<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class UsersSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'carwashadmin'],
            [
                'name' => 'Bosh Administrator',
                'password' => 'carwash_admin01',
                'role' => UserRole::ADMIN,
                'phone' => '998944061918',
                'is_active' => true,
                'telegram_allowed' => true,
            ]
        );

        if (! $admin->telegram_allowed) {
            $admin->forceFill(['telegram_allowed' => true])->save();
        }
    }
}
