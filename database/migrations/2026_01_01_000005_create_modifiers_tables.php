<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modifiers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('group_name', 80)->index();
            $table->decimal('price_delta', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_item_modifier', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('modifier_id')->constrained('modifiers')->cascadeOnDelete();
            $table->boolean('is_required')->default(false);
            $table->unsignedTinyInteger('max_selections')->default(1);
            $table->unique(['menu_item_id', 'modifier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_modifier');
        Schema::dropIfExists('modifiers');
    }
};
