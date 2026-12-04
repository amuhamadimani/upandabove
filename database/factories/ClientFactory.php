<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ClientFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999);

        return ['id' => sprintf('C%03d', $n), 'name' => "Client $n", 'logo' => 'assets/clients/orbit.svg', 'sort' => $n, 'updated_by' => 'tester'];
    }
}
