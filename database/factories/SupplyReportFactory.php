<?php

namespace Database\Factories;

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplyReport>
 */
class SupplyReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'area_id' => Area::factory(),
            'status' => fake()->randomElement(SupplyStatus::cases()),
            'reported_at' => fake()->dateTimeBetween('-7 days', 'now'),
            'device_hash' => hash('sha256', fake()->uuid()),
            'ip_hash' => hash('sha256', 'ip:'.fake()->unique()->ipv4()),
            'is_demo' => false,
        ];
    }

    /**
     * Indicate that water supply arrived.
     */
    public function came(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupplyStatus::Came,
        ]);
    }

    /**
     * Indicate that no water supply arrived.
     */
    public function none(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupplyStatus::None,
        ]);
    }

    /**
     * Indicate that this report is demo data.
     */
    public function demo(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_demo' => true,
        ]);
    }
}
