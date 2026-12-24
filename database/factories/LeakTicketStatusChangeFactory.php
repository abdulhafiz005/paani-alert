<?php

namespace Database\Factories;

use App\Enums\LeakTicketStatus;
use App\Models\LeakTicket;
use App\Models\LeakTicketStatusChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeakTicketStatusChange>
 */
class LeakTicketStatusChangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'leak_ticket_id' => LeakTicket::factory(),
            'user_id' => User::factory()->admin(),
            'from_status' => LeakTicketStatus::Open,
            'to_status' => LeakTicketStatus::InProgress,
            'changed_at' => now(),
        ];
    }
}
