<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 50)->unique();
            $table->string('name', 150);
            $table->string('unit', 20);
            $table->decimal('current_stock', 12, 4)->default(0);
            $table->decimal('reorder_level', 12, 4)->default(0);
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('menu_item_recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->noActionOnDelete();
            $table->decimal('quantity_required', 12, 4);
            $table->unique(['menu_item_id', 'ingredient_id']);
            $table->timestamps();
        });

        Schema::create('inventory_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')->constrained('ingredients')->noActionOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->string('type', 30)->index();
            $table->decimal('quantity_change', 12, 4);
            $table->decimal('balance_after', 12, 4);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('menu_item_recipes');
        Schema::dropIfExists('ingredients');
    }
};
