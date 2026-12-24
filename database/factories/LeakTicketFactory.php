<?php

namespace Database\Factories;

use App\Enums\LeakTicketStatus;
use App\Models\LeakTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeakTicket>
 */
class LeakTicketFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lat' => fake()->randomFloat(7, 24.8000000, 25.0000000),
            'lng' => fake()->randomFloat(7, 66.9500000, 67.2000000),
            'status' => LeakTicketStatus::Open,
            'report_count' => 1,
            'first_seen_at' => fake()->dateTimeBetween('-7 days', 'now'),
            'is_demo' => false,
        ];
    }

    /**
     * Indicate that the leak ticket is in progress.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => LeakTicketStatus::InProgress,
        ]);
    }

    /**
     * Indicate that the leak ticket is seeded demo data.
     */
    public function demo(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_demo' => true,
        ]);
    }

    /**
     * Indicate that the leak ticket has been resolved.
     */
    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => LeakTicketStatus::Resolved,
        ]);
    }
}
