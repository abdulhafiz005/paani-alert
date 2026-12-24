<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('leak_tickets', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('first_seen_at');
        });

        // Label tickets created by the demo seeder before this flag existed (demo photos are leaks/demo-*.jpg).
        DB::table('leak_tickets')
            ->whereIn('id', DB::table('leak_reports')->select('leak_ticket_id')->where('photo_path', 'like', 'leaks/demo-%'))
            ->update(['is_demo' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leak_tickets', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};
