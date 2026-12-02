<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\PromoCode;
use App\Models\RestaurantSetting;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Setup & Master Data')]
class SetupDashboard extends Component
{
    use GuardsSetupAccess;

    public function render()
    {
        $metrics = [
            'activeCategories' => Category::query()->where('is_active', true)->count(),
            'availableItems' => MenuItem::query()->where('is_available', true)->count(),
            'totalItems' => MenuItem::query()->count(),
            'activeTables' => DiningTable::query()->where('is_active', true)->count(),
            'totalTables' => DiningTable::query()->count(),
            'activePromos' => PromoCode::query()->where('is_active', true)->count(),
        ];

        $sstEnabled = (bool) RestaurantSetting::getValue('sst_enabled', false);
        $sstRate = (float) RestaurantSetting::getValue('sst_rate', 0);
        $serviceChargeEnabled = (bool) RestaurantSetting::getValue('service_charge_enabled', false);
        $serviceChargeRate = (float) RestaurantSetting::getValue('service_charge_rate', 0);
        $cashRoundingEnabled = (bool) RestaurantSetting::getValue('cash_rounding_enabled', false);

        return view('livewire.setup.setup-dashboard', [
            'metrics' => $metrics,
            'sstEnabled' => $sstEnabled,
            'sstRate' => $sstRate,
            'serviceChargeEnabled' => $serviceChargeEnabled,
            'serviceChargeRate' => $serviceChargeRate,
            'cashRoundingEnabled' => $cashRoundingEnabled,
        ]);
    }
}
