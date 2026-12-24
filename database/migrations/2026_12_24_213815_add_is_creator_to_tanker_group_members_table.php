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
        Schema::table('tanker_group_members', function (Blueprint $table) {
            $table->boolean('is_creator')->default(false)->after('shares');
        });

        // The creator is always the group's first member.
        DB::table('tanker_group_members')
            ->whereIn('id', DB::table('tanker_group_members')->selectRaw('min(id)')->groupBy('tanker_group_id'))
            ->update(['is_creator' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tanker_group_members', function (Blueprint $table) {
            $table->dropColumn('is_creator');
        });
    }
};
