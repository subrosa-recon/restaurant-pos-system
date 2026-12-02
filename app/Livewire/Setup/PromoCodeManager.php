<?php

declare(strict_types=1);

namespace App\Livewire\Setup;

use App\Livewire\Setup\Concerns\GuardsSetupAccess;
use App\Models\AuditLog;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Promo Codes')]
class PromoCodeManager extends Component
{
    use GuardsSetupAccess;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $discount_type = 'percentage';

    public $discount_value = '';

    public $min_order_amount = '0.00';

    public $max_discount_amount = '';

    public $usage_limit = '';

    public ?string $starts_at = null;

    public ?string $expires_at = null;

    public bool $is_active = true;

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showModal = true;
        $this->resetValidation();
    }

    public function editPromo(int $promoId): void
    {
        $promo = PromoCode::query()->findOrFail($promoId);

        $this->editingId = $promo->id;
        $this->code = $promo->code;
        $this->name = $promo->name;
        $this->discount_type = $promo->discount_type;
        $this->discount_value = (string) $promo->discount_value;
        $this->min_order_amount = (string) $promo->min_order_amount;
        $this->max_discount_amount = $promo->max_discount_amount === null ? '' : (string) $promo->max_discount_amount;
        $this->usage_limit = $promo->usage_limit === null ? '' : (string) $promo->usage_limit;
        $this->starts_at = $promo->starts_at?->format('Y-m-d\TH:i');
        $this->expires_at = $promo->expires_at?->format('Y-m-d\TH:i');
        $this->is_active = $promo->is_active;
        $this->showModal = true;
        $this->resetValidation();
    }

    public function savePromo(): void
    {
        $this->code = strtoupper(trim($this->code));
        $this->max_discount_amount = filled($this->max_discount_amount) ? $this->max_discount_amount : null;
        $this->usage_limit = filled($this->usage_limit) ? $this->usage_limit : null;
        $this->starts_at = filled($this->starts_at) ? $this->starts_at : null;
        $this->expires_at = filled($this->expires_at) ? $this->expires_at : null;

        $promo = $this->editingId === null
            ? null
            : PromoCode::query()->findOrFail($this->editingId);

        $expiryRules = ['nullable', 'date'];

        if (filled($this->starts_at)) {
            $expiryRules[] = 'after_or_equal:starts_at';
        }

        $validated = $this->validate([
            'code' => [
                'required',
                'string',
                'alpha_num',
                'max:50',
                Rule::unique('promo_codes', 'code')->ignore($promo?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'discount_type' => ['required', 'in:percentage,fixed'],
            'discount_value' => [
                'required',
                'numeric',
                'min:0.01',
                $this->discount_type === 'percentage' ? 'max:100' : 'max:99999.99',
            ],
            'min_order_amount' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0.01', 'max:99999.99'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => $expiryRules,
            'is_active' => ['boolean'],
        ]);

        $oldValues = $promo === null ? null : $this->snapshot($promo);

        $attributes = [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'discount_type' => $validated['discount_type'],
            'discount_value' => $validated['discount_value'],
            'min_order_amount' => $validated['min_order_amount'],
            'max_discount_amount' => filled($validated['max_discount_amount']) ? $validated['max_discount_amount'] : null,
            'usage_limit' => filled($validated['usage_limit']) ? (int) $validated['usage_limit'] : null,
            'starts_at' => filled($validated['starts_at']) ? $validated['starts_at'] : null,
            'expires_at' => filled($validated['expires_at']) ? $validated['expires_at'] : null,
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($promo === null) {
            $promo = PromoCode::query()->create($attributes);
            $action = 'promo_code.created';
            $message = 'Promo code created.';
        } else {
            $promo->fill($attributes)->save();
            $action = 'promo_code.updated';
            $message = 'Promo code updated.';
        }

        AuditLog::record($action, $promo, $oldValues, $this->snapshot($promo));

        $this->showModal = false;
        $this->resetForm();
        session()->flash('status', $message);
    }

    public function toggleActive(int $promoId): void
    {
        $promo = PromoCode::query()->findOrFail($promoId);
        $oldValues = ['is_active' => $promo->is_active];

        $promo->forceFill(['is_active' => ! $promo->is_active])->save();

        AuditLog::record(
            'promo_code.status_toggled',
            $promo,
            $oldValues,
            ['is_active' => $promo->is_active],
        );

        session()->flash('status', $promo->is_active ? 'Promo code activated.' : 'Promo code deactivated.');
    }

    public function deletePromo(int $promoId): void
    {
        $promo = PromoCode::query()->findOrFail($promoId);
        $oldValues = $this->snapshot($promo);

        $promo->delete();

        AuditLog::record('promo_code.deleted', $promo, $oldValues, null);

        session()->flash('status', 'Promo code deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function render()
    {
        $promos = PromoCode::query()
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['[%]', '[_]'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('code', 'like', $term)
                        ->orWhere('name', 'like', $term);
                });
            })
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->get();

        return view('livewire.setup.promo-code-manager', [
            'promos' => $promos,
            'statuses' => $promos->mapWithKeys(fn (PromoCode $promo): array => [$promo->id => $this->statusFor($promo)]),
        ]);
    }

    public function statusFor(PromoCode $promo): string
    {
        $now = now();

        if (! $promo->is_active) {
            return 'Inactive';
        }

        if ($promo->expires_at !== null && $promo->expires_at->lt($now)) {
            return 'Expired';
        }

        if ($promo->starts_at !== null && $promo->starts_at->gt($now)) {
            return 'Scheduled';
        }

        if ($promo->usage_limit !== null && $promo->times_used >= $promo->usage_limit) {
            return 'Exhausted';
        }

        return 'Active';
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(PromoCode $promo): array
    {
        return [
            'code' => $promo->code,
            'name' => $promo->name,
            'discount_type' => $promo->discount_type,
            'discount_value' => (string) $promo->discount_value,
            'min_order_amount' => (string) $promo->min_order_amount,
            'max_discount_amount' => $promo->max_discount_amount === null ? null : (string) $promo->max_discount_amount,
            'usage_limit' => $promo->usage_limit,
            'times_used' => $promo->times_used,
            'starts_at' => $promo->starts_at?->toDateTimeString(),
            'expires_at' => $promo->expires_at?->toDateTimeString(),
            'is_active' => $promo->is_active,
        ];
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'code',
            'name',
            'discount_type',
            'discount_value',
            'min_order_amount',
            'max_discount_amount',
            'usage_limit',
            'starts_at',
            'expires_at',
        ]);

        $this->discount_type = 'percentage';
        $this->min_order_amount = '0.00';
        $this->is_active = true;
        $this->resetValidation();
    }
}
