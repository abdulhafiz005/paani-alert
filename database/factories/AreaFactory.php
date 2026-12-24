<?php

namespace Database\Factories;

use App\Models\Area;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Area>
 */
class AreaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city(),
            'name_ur' => 'علاقہ',
            'lat' => fake()->randomFloat(7, 24.8000000, 25.0000000),
            'lng' => fake()->randomFloat(7, 66.9500000, 67.2000000),
        ];
    }
}
