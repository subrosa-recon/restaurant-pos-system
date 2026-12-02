<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Order extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_number', 'order_type', 'status', 'payment_status', 'dining_table_id',
        'pos_shift_id', 'promo_code_id', 'created_by', 'customer_name', 'customer_phone',
        'guest_session_token', 'subtotal', 'discount_amount', 'service_charge_amount',
        'sst_amount', 'rounding_adjustment', 'grand_total', 'special_instructions',
        'confirmed_at', 'prepared_at', 'served_at', 'completed_at', 'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
            'sst_amount' => 'decimal:2',
            'rounding_adjustment' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'prepared_at' => 'datetime',
            'served_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public static function generateOrderNumber(): string
    {
        $prefix = (string) config('restaurant.ordering.order_number_prefix', 'ORD');
        $date = now()->format('Ymd');
        $base = "{$prefix}-{$date}-";

        // Lock the latest matching row inside the caller's transaction when
        // one exists; the unique index remains the final concurrency guard.
        $latest = static::query()
            ->where('order_number', 'like', $base.'%')
            ->orderByDesc('order_number')
            ->lockForUpdate()
            ->value('order_number');

        $sequence = $latest === null ? 1 : ((int) Str::afterLast($latest, '-') + 1);
        $candidate = $base.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

        // Outside a transaction, lockForUpdate is not sufficient; safely find
        // the next free sequence in the unlikely event of a racing request.
        while (static::withTrashed()->where('order_number', $candidate)->exists()) {
            $sequence++;
            $candidate = $base.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    public function posShift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class);
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inventoryTransactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value]);
    }
}
