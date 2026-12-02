<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Modifier;
use App\Models\PromoCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MenuAndInventorySeeder extends Seeder
{
    public function run(): void
    {
        $categoryDefinitions = [
            ['Signature Mains', 'signature-mains', 'House favourites and grilled mains.', 1],
            ['Rice & Noodles', 'rice-noodles', 'Local rice and wok-fried noodle dishes.', 2],
            ['Beverages', 'beverages', 'Hot and cold drinks.', 3],
            ['Desserts & Sides', 'desserts-sides', 'Sweet treats and add-ons.', 4],
        ];

        $categories = [];

        foreach ($categoryDefinitions as [$name, $slug, $description, $sortOrder]) {
            $categories[$slug] = Category::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'sort_order' => $sortOrder, 'is_active' => true],
            );
        }

        $itemDefinitions = [
            ['NASI-AYAM', 'Nasi Lemak Ayam Berempah', 'rice-noodles', 'Fragrant coconut rice with spiced fried chicken, sambal and condiments.', 14.90, 5.20, 'hot_kitchen', 15, true],
            ['CKT-SPECIAL', 'Char Kway Teow Special', 'rice-noodles', 'Wok-fried flat rice noodles with prawns, egg and chives.', 12.50, 4.10, 'hot_kitchen', 12, true],
            ['CHICKEN-CHOP', 'Grilled Chicken Chop', 'signature-mains', 'Grilled chicken with pepper sauce and seasonal vegetables.', 18.90, 7.50, 'hot_kitchen', 18, true],
            ['BEEF-BURGER', 'Sabah Beef Burger', 'signature-mains', 'Local beef patty, lettuce, tomato and house sauce.', 17.50, 7.00, 'hot_kitchen', 15, false],
            ['TEH-TARIK', 'Teh Tarik Kaw', 'beverages', 'Strong pulled tea with condensed milk.', 3.80, 0.80, 'bar', 4, false],
            ['LEMON-TEA', 'Iced Lemon Tea', 'beverages', 'Black tea with fresh lemon, served over ice.', 4.50, 1.00, 'bar', 3, false],
            ['CENDOL', 'Cendol Gula Melaka', 'desserts-sides', 'Shaved ice, pandan jelly, coconut milk and gula Melaka.', 6.90, 2.00, 'dessert', 5, true],
            ['FRIES', 'Crispy Shoestring Fries', 'desserts-sides', 'Golden fries with a light seasoning.', 5.90, 1.50, 'hot_kitchen', 6, false],
        ];

        $items = [];

        foreach ($itemDefinitions as [$sku, $name, $categorySlug, $description, $price, $cost, $station, $prepTime, $featured]) {
            $slug = Str::slug($name);

            $items[$sku] = MenuItem::query()->updateOrCreate(
                ['sku' => $sku],
                [
                    'category_id' => $categories[$categorySlug]->id,
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $description,
                    'price' => $price,
                    'cost_price' => $cost,
                    'prep_station' => $station,
                    'prep_time_minutes' => $prepTime,
                    'is_available' => true,
                    'is_featured' => $featured,
                    'sort_order' => count($items),
                ],
            );
        }

        $modifierDefinitions = [
            ['Extra Fried Egg', 'Add-ons', 2.00],
            ['Less Ice', 'Drink preference', 0.00],
            ['Extra Spicy', 'Spice level', 0.00],
        ];

        $modifiers = [];

        foreach ($modifierDefinitions as [$name, $group, $delta]) {
            $modifiers[$name] = Modifier::query()->updateOrCreate(
                ['name' => $name, 'group_name' => $group],
                ['price_delta' => $delta, 'is_active' => true],
            );
        }

        $items['NASI-AYAM']->modifiers()->syncWithoutDetaching([
            $modifiers['Extra Fried Egg']->id => ['is_required' => false, 'max_selections' => 2],
            $modifiers['Extra Spicy']->id => ['is_required' => false, 'max_selections' => 1],
        ]);
        $items['LEMON-TEA']->modifiers()->syncWithoutDetaching([
            $modifiers['Less Ice']->id => ['is_required' => false, 'max_selections' => 1],
        ]);

        $ingredientDefinitions = [
            ['ING-CHICKEN', 'Chicken Thigh', 'kg', 18.0000, 5.0000, 16.5000],
            ['ING-RICE', 'Fragrant Rice', 'kg', 25.0000, 8.0000, 7.2000],
            ['ING-TEA', 'Black Tea Leaves', 'kg', 4.0000, 1.0000, 28.0000],
            ['ING-MILK', 'Fresh Milk', 'litre', 12.0000, 4.0000, 8.5000],
            ['ING-OIL', 'Cooking Oil', 'litre', 20.0000, 5.0000, 7.0000],
        ];

        $ingredients = [];

        foreach ($ingredientDefinitions as [$sku, $name, $unit, $stock, $reorder, $cost]) {
            $ingredients[$sku] = Ingredient::query()->updateOrCreate(
                ['sku' => $sku],
                [
                    'name' => $name,
                    'unit' => $unit,
                    'current_stock' => $stock,
                    'reorder_level' => $reorder,
                    'unit_cost' => $cost,
                    'is_active' => true,
                ],
            );
        }

        $recipes = [
            ['NASI-AYAM', 'ING-CHICKEN', 0.2500],
            ['NASI-AYAM', 'ING-RICE', 0.1800],
            ['NASI-AYAM', 'ING-OIL', 0.0300],
            ['TEH-TARIK', 'ING-TEA', 0.0080],
            ['TEH-TARIK', 'ING-MILK', 0.1200],
            ['CKT-SPECIAL', 'ING-OIL', 0.0250],
        ];

        foreach ($recipes as [$itemSku, $ingredientSku, $quantity]) {
            $items[$itemSku]->recipes()->updateOrCreate(
                ['ingredient_id' => $ingredients[$ingredientSku]->id],
                ['quantity_required' => $quantity],
            );
        }

        $promos = [
            ['WELCOME10', 'Welcome 10% Off', 'percentage', 10.00, 20.00, 10.00],
            ['RM5OFF', 'RM5 Off Orders', 'fixed', 5.00, 30.00, null],
        ];

        foreach ($promos as [$code, $name, $type, $value, $minimum, $maximum]) {
            PromoCode::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'discount_type' => $type,
                    'discount_value' => $value,
                    'min_order_amount' => $minimum,
                    'max_discount_amount' => $maximum,
                    'usage_limit' => null,
                    'times_used' => 0,
                    'starts_at' => null,
                    'expires_at' => null,
                    'is_active' => true,
                ],
            );
        }
    }
}
