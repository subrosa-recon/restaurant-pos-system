<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->noActionOnDelete();
            $table->foreignId('pos_shift_id')->nullable()->constrained('pos_shifts')->noActionOnDelete();
            $table->foreignId('received_by')->constrained('users')->noActionOnDelete();
            $table->string('payment_reference', 60)->unique();
            $table->string('payment_method', 30)->index();
            $table->decimal('amount_due', 12, 2);
            $table->decimal('amount_tendered', 12, 2);
            $table->decimal('change_given', 12, 2)->default(0);
            $table->string('external_txn_ref', 100)->nullable();
            $table->string('status', 20)->default('captured')->index();
            $table->timestamp('paid_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
