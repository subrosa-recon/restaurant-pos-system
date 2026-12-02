<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->noActionOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('name', 150);
            $table->string('slug', 170)->unique();
            $table->string('description', 1000)->nullable();
            $table->decimal('price', 12, 2);
            $table->decimal('cost_price', 12, 2)->default(0);
            $table->string('image_path', 255)->nullable();
            $table->string('prep_station', 50)->default('kitchen')->index();
            $table->unsignedSmallInteger('prep_time_minutes')->default(10);
            $table->boolean('is_available')->default(true)->index();
            $table->boolean('is_featured')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
