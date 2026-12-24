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
        Schema::create('tanker_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tanker_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('phone');
            $table->unsignedSmallInteger('shares');
            $table->string('token_hash', 64)->unique();
            $table->string('device_hash', 64);
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();

            $table->unique(['tanker_group_id', 'device_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tanker_group_members');
    }
};
