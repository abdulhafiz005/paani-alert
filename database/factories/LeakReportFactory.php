<?php

namespace Database\Factories;

use App\Models\LeakReport;
use App\Models\LeakTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeakReport>
 */
class LeakReportFactory extends Factory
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
            'photo_path' => 'leaks/'.fake()->uuid().'.jpg',
            'note' => fake()->sentence(),
            'lat' => fake()->randomFloat(7, 24.8000000, 25.0000000),
            'lng' => fake()->randomFloat(7, 66.9500000, 67.2000000),
            'device_hash' => hash('sha256', fake()->uuid()),
            'ip_hash' => hash('sha256', 'ip:'.fake()->ipv4()),
        ];
    }

    /**
     * Indicate that the leak report has no note.
     */
    public function withoutNote(): static
    {
        return $this->state(fn (array $attributes) => [
            'note' => null,
        ]);
    }
}
