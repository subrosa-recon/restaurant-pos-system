<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ingredient extends Model
{
    use SoftDeletes;

    protected $fillable = ['sku', 'name', 'unit', 'current_stock', 'reorder_level', 'unit_cost', 'is_active'];

    protected function casts(): array
    {
        return [
            'current_stock' => 'decimal:4',
            'reorder_level' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'is_active' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(MenuItemRecipe::class);
    }

    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'menu_item_recipes')
            ->withPivot(['quantity_required'])
            ->withTimestamps();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function isLowStock(): bool
    {
        return (float) $this->current_stock <= (float) $this->reorder_level;
    }
}
