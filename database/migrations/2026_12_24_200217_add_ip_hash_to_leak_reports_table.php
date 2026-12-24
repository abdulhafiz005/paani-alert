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
        Schema::table('leak_reports', function (Blueprint $table) {
            $table->string('ip_hash', 64)->nullable()->after('device_hash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leak_reports', function (Blueprint $table) {
            $table->dropColumn('ip_hash');
        });
    }
};
