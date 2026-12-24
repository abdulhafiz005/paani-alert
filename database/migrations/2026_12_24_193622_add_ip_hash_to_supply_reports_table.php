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
        Schema::table('supply_reports', function (Blueprint $table) {
            $table->string('ip_hash', 64)->nullable()->after('device_hash');
            $table->index(['area_id', 'ip_hash', 'reported_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('supply_reports', function (Blueprint $table) {
            $table->dropIndex(['area_id', 'ip_hash', 'reported_at']);
            $table->dropColumn('ip_hash');
        });
    }
};
