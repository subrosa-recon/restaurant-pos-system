<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DiningTable;
use App\Models\RestaurantSetting;
use Illuminate\Database\Seeder;

class RestaurantSetupSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['restaurant_name', 'Restoran Digital POS', 'string'],
            ['restaurant_address', 'Lot 12, Jalan Gaya, 88000 Kota Kinabalu, Sabah', 'string'],
            ['restaurant_phone', '+60 88-123 456', 'string'],
            ['sst_enabled', true, 'boolean'],
            ['sst_rate', 0.06, 'float'],
            ['service_charge_enabled', true, 'boolean'],
            ['service_charge_rate', 0.10, 'float'],
            ['receipt_footer', 'Thank you for dining with us!', 'string'],
        ];

        foreach ($settings as [$key, $value, $type]) {
            RestaurantSetting::setValue($key, $value, 'restaurant', $type);
        }

        $tables = [];

        foreach (range(1, 6) as $number) {
            $tables[] = [sprintf('T-%02d', $number), 'Main Hall', 4];
        }

        foreach (range(7, 8) as $number) {
            $tables[] = [sprintf('T-%02d', $number), 'Patio', 2];
        }

        $tables[] = ['VIP-01', 'VIP Room', 8];
        $tables[] = ['VIP-02', 'VIP Room', 8];

        foreach ($tables as [$number, $zone, $capacity]) {
            DiningTable::query()->updateOrCreate(
                ['table_number' => $number],
                [
                    'zone' => $zone,
                    'capacity' => $capacity,
                    'qr_token' => substr(hash('sha256', 'restaurant-stage2:'.$number), 0, 32),
                    'status' => 'available',
                    'is_active' => true,
                ],
            );
        }
    }
}
