<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class DiningTable extends Model
{
    use SoftDeletes;

    protected $fillable = ['table_number', 'zone', 'capacity', 'qr_token', 'status', 'is_active'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'is_active' => 'boolean', 'deleted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $table): void {
            if (blank($table->qr_token)) {
                $table->qr_token = Str::random(32);
            }
        });
    }

    public function getOrderUrlAttribute(): string
    {
        return url('/order/table/'.$this->qr_token);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
