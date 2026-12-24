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
        Schema::create('leak_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leak_ticket_id')->constrained()->cascadeOnDelete();
            $table->string('photo_path');
            $table->text('note')->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('device_hash', 64);
            $table->timestamps();

            $table->index(['leak_ticket_id', 'created_at']);
            $table->index(['device_hash', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leak_reports');
    }
};
