<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('order_type', 30)->index();
            $table->string('status', 30)->index();
            $table->string('payment_status', 30)->default('unpaid')->index();
            $table->foreignId('dining_table_id')->nullable()->constrained('dining_tables')->noActionOnDelete();
            $table->foreignId('pos_shift_id')->nullable()->constrained('pos_shifts')->noActionOnDelete();
            $table->foreignId('promo_code_id')->nullable()->constrained('promo_codes')->noActionOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->string('guest_session_token', 64)->nullable()->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('service_charge_amount', 12, 2)->default(0);
            $table->decimal('sst_amount', 12, 2)->default(0);
            $table->decimal('rounding_adjustment', 6, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->string('special_instructions', 500)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('ALTER TABLE inventory_transactions ADD CONSTRAINT inventory_transactions_order_id_foreign FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE NO ACTION');

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items')->noActionOnDelete();
            $table->string('item_name_snapshot', 150);
            $table->decimal('unit_price_snapshot', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('modifiers_total', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->string('kitchen_status', 30)->default('queued')->index();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('order_item_modifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('modifier_id')->nullable()->constrained('modifiers')->noActionOnDelete();
            $table->string('modifier_name_snapshot', 100);
            $table->decimal('price_delta_snapshot', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_modifiers');
        Schema::dropIfExists('order_items');
        Schema::table('inventory_transactions', function (Blueprint $table): void {
            $table->dropForeign('inventory_transactions_order_id_foreign');
        });
        Schema::dropIfExists('orders');
    }
};
