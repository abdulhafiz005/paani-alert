<?php

namespace Database\Factories;

use App\Models\TankerGroup;
use App\Models\TankerGroupMember;
use App\Support\TankerToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TankerGroupMember>
 */
class TankerGroupMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tanker_group_id' => TankerGroup::factory(),
            'name' => fake()->firstName(),
            'phone' => '+923'.fake()->numerify('#########'),
            'shares' => 1,
            'is_creator' => false,
            'token_hash' => TankerToken::generate()['hash'],
            'device_hash' => hash('sha256', fake()->uuid()),
            'ip_hash' => hash('sha256', fake()->ipv4()),
        ];
    }

    /**
     * Indicate that this member started the group.
     */
    public function creator(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_creator' => true,
        ]);
    }

    /**
     * Use a known plain member token so tests can open the private page.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes) => [
            'token_hash' => TankerToken::hash($token),
        ]);
    }
}
