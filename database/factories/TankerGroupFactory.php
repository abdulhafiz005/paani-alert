<?php

namespace Database\Factories;

use App\Enums\TankerGroupStatus;
use App\Models\Area;
use App\Models\TankerGroup;
use App\Support\TankerToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TankerGroup>
 */
class TankerGroupFactory extends Factory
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
            'lane_landmark' => 'Street '.fake()->numberBetween(1, 40).', near '.fake()->randomElement(['the mosque', 'the bakery', 'the park gate', 'the school']),
            'shares_needed' => 4,
            'total_price_pkr' => 6000,
            'status' => TankerGroupStatus::Forming,
            'is_demo' => false,
        ];
    }

    /**
     * Indicate that the group is seeded demo data.
     */
    public function demo(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_demo' => true,
        ]);
    }

    /**
     * Indicate that every share has been claimed.
     */
    public function full(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TankerGroupStatus::Full,
        ]);
    }

    /**
     * Assign a driver whose link is valid for $hours (negative for an already expired link).
     */
    public function withDriver(string $driverToken, int $hours = 12, TankerGroupStatus $status = TankerGroupStatus::DriverAssigned): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'driver_name' => fake()->name(),
            'driver_phone' => '+923'.fake()->numerify('#########'),
            'driver_token_hash' => TankerToken::hash($driverToken),
            'driver_link_expires_at' => now()->addHours($hours),
            'driver_assigned_at' => now(),
        ]);
    }
}
