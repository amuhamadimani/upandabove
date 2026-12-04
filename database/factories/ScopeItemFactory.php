<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ScopeItemFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999);

        return ['id' => sprintf('SC%02d', $n), 'name' => "Scope $n", 'status' => 'Active', 'sort' => $n];
    }
}
