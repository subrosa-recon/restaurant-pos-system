<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('table_number', 30)->unique();
            $table->string('zone', 50)->default('Main Hall');
            $table->unsignedSmallInteger('capacity')->default(4);
            $table->string('qr_token', 64)->unique();
            $table->string('status', 30)->default('available')->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dining_tables');
    }
};
