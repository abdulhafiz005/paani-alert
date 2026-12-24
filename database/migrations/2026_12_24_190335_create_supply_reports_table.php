<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('supply_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->timestamp('reported_at');
            $table->string('device_hash', 64);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['area_id', 'reported_at']);
            $table->index(['area_id', 'device_hash', 'reported_at']);
            $table->index(['is_demo', 'reported_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supply_reports');
    }
};
