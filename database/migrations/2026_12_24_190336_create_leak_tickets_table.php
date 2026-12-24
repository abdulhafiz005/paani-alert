<?php

use App\Enums\LeakTicketStatus;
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
        Schema::create('leak_tickets', function (Blueprint $table) {
            $table->id();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('status')->default(LeakTicketStatus::Open->value);
            $table->unsignedInteger('report_count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamps();

            $table->index(['status', 'first_seen_at']);
            $table->index(['lat', 'lng']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leak_tickets');
    }
};
