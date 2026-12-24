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
        Schema::create('tanker_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->string('lane_landmark', 120);
            $table->unsignedSmallInteger('shares_needed');
            $table->unsignedInteger('total_price_pkr');
            $table->string('status')->index();
            $table->boolean('is_demo')->default(false);
            $table->string('driver_name', 60)->nullable();
            $table->text('driver_phone')->nullable();
            $table->string('driver_token_hash', 64)->nullable()->unique();
            $table->timestamp('driver_link_expires_at')->nullable();
            $table->timestamp('driver_assigned_at')->nullable();
            $table->foreignId('driver_assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->double('tanker_lat')->nullable();
            $table->double('tanker_lng')->nullable();
            $table->timestamp('tanker_location_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['area_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tanker_groups');
    }
};
