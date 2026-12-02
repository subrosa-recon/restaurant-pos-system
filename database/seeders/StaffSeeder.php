<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class StaffSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $staff = [
            ['username' => 'superadmin', 'name' => 'System Owner', 'email' => 'superadmin@restaurant.local', 'role' => StaffRole::SUPER_ADMIN],
            ['username' => 'manager', 'name' => 'Restaurant Manager', 'email' => 'manager@restaurant.local', 'role' => StaffRole::MANAGER],
            ['username' => 'cashier1', 'name' => 'Front Cashier 1', 'email' => 'cashier1@restaurant.local', 'role' => StaffRole::CASHIER],
            ['username' => 'waiter1', 'name' => 'Floor Waiter 1', 'email' => 'waiter1@restaurant.local', 'role' => StaffRole::WAITER],
            ['username' => 'kitchen1', 'name' => 'Head Chef KDS', 'email' => 'kitchen1@restaurant.local', 'role' => StaffRole::KITCHEN],
        ];

        foreach ($staff as $record) {
            User::withTrashed()->firstOrCreate(
                ['username' => $record['username']],
                [
                    'name' => $record['name'],
                    'email' => $record['email'],
                    'password' => 'Password123!',
                    'pin_code' => in_array($record['role'], [StaffRole::SUPER_ADMIN, StaffRole::MANAGER], true)
                        ? '123456'
                        : null,
                    'role' => $record['role'],
                    'is_active' => true,
                ],
            );
        }
    }
}
