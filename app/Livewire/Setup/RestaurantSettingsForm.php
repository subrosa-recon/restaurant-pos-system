<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\RestaurantSetting;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Restaurant & Tax Settings')]
class RestaurantSettingsForm extends Component
{
    use GuardsSetupAccess;

    public string $restaurant_name = '';

    public string $restaurant_address = '';

    public string $restaurant_phone = '';

    public bool $sst_enabled = false;

    public $sst_rate_percent = '0';

    public bool $service_charge_enabled = false;

    public $service_charge_rate_percent = '0';

    public bool $cash_rounding_enabled = false;

    public string $receipt_footer = '';

    public $previewSubtotal = '100.00';

    public function mount(): void
    {
        $this->restaurant_name = (string) RestaurantSetting::getValue('restaurant_name', config('restaurant.name'));
        $this->restaurant_address = (string) RestaurantSetting::getValue('restaurant_address', '');
        $this->restaurant_phone = (string) RestaurantSetting::getValue('restaurant_phone', '');
        $this->sst_enabled = (bool) RestaurantSetting::getValue('sst_enabled', config('restaurant.tax.sst_enabled'));
        $this->sst_rate_percent = $this->percentFromRate((float) RestaurantSetting::getValue('sst_rate', config('restaurant.tax.sst_rate')));
        $this->service_charge_enabled = (bool) RestaurantSetting::getValue('service_charge_enabled', config('restaurant.tax.service_charge_enabled'));
        $this->service_charge_rate_percent = $this->percentFromRate((float) RestaurantSetting::getValue('service_charge_rate', config('restaurant.tax.service_charge_rate')));
        $this->cash_rounding_enabled = (bool) RestaurantSetting::getValue('cash_rounding_enabled', true);
        $this->receipt_footer = (string) RestaurantSetting::getValue('receipt_footer', '');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'restaurant_name' => ['required', 'string', 'max:120'],
            'restaurant_address' => ['required', 'string', 'max:300'],
            'restaurant_phone' => ['required', 'string', 'max:40'],
            'sst_enabled' => ['boolean'],
            'sst_rate_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'service_charge_enabled' => ['boolean'],
            'service_charge_rate_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'cash_rounding_enabled' => ['boolean'],
            'receipt_footer' => ['nullable', 'string', 'max:300'],
            'previewSubtotal' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ]);

        $oldValues = $this->currentSettings();
        $sstRate = round((float) $validated['sst_rate_percent'] / 100, 4);
        $serviceChargeRate = round((float) $validated['service_charge_rate_percent'] / 100, 4);

        DB::transaction(function () use ($validated, $sstRate, $serviceChargeRate): void {
            RestaurantSetting::setValue('restaurant_name', $validated['restaurant_name'], 'restaurant', 'string');
            RestaurantSetting::setValue('restaurant_address', $validated['restaurant_address'], 'restaurant', 'string');
            RestaurantSetting::setValue('restaurant_phone', $validated['restaurant_phone'], 'restaurant', 'string');
            RestaurantSetting::setValue('sst_enabled', (bool) $validated['sst_enabled'], 'tax', 'boolean');
            RestaurantSetting::setValue('sst_rate', $sstRate, 'tax', 'float');
            RestaurantSetting::setValue('service_charge_enabled', (bool) $validated['service_charge_enabled'], 'tax', 'boolean');
            RestaurantSetting::setValue('service_charge_rate', $serviceChargeRate, 'tax', 'float');
            RestaurantSetting::setValue('cash_rounding_enabled', (bool) $validated['cash_rounding_enabled'], 'pos', 'boolean');
            RestaurantSetting::setValue('receipt_footer', filled($validated['receipt_footer']) ? $validated['receipt_footer'] : null, 'restaurant', 'string');
        });

        AuditLog::record('restaurant_settings.updated', null, $oldValues, $this->currentSettings());

        session()->flash('status', 'Restaurant and tax settings saved.');
    }

    public function render()
    {
        $subtotal = round(max(0, (float) $this->previewSubtotal), 2);
        $serviceCharge = $this->service_charge_enabled
            ? round($subtotal * ((float) $this->service_charge_rate_percent / 100), 2)
            : 0.0;
        $taxableBase = $subtotal + $serviceCharge;
        $sst = $this->sst_enabled
            ? round($taxableBase * ((float) $this->sst_rate_percent / 100), 2)
            : 0.0;
        $total = round($subtotal + $serviceCharge + $sst, 2);
        $roundedTotal = $this->cash_rounding_enabled ? round($total / 0.05) * 0.05 : $total;

        return view('livewire.setup.restaurant-settings-form', [
            'preview' => [
                'subtotal' => $subtotal,
                'serviceCharge' => $serviceCharge,
                'sst' => $sst,
                'total' => $total,
                'roundedTotal' => round($roundedTotal, 2),
                'roundingAdjustment' => round($roundedTotal - $total, 2),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function currentSettings(): array
    {
        return [
            'restaurant_name' => RestaurantSetting::getValue('restaurant_name'),
            'restaurant_address' => RestaurantSetting::getValue('restaurant_address'),
            'restaurant_phone' => RestaurantSetting::getValue('restaurant_phone'),
            'sst_enabled' => RestaurantSetting::getValue('sst_enabled'),
            'sst_rate' => RestaurantSetting::getValue('sst_rate'),
            'service_charge_enabled' => RestaurantSetting::getValue('service_charge_enabled'),
            'service_charge_rate' => RestaurantSetting::getValue('service_charge_rate'),
            'cash_rounding_enabled' => RestaurantSetting::getValue('cash_rounding_enabled'),
            'receipt_footer' => RestaurantSetting::getValue('receipt_footer'),
        ];
    }

    private function percentFromRate(float $rate): float
    {
        return round($rate * 100, 4);
    }
}
