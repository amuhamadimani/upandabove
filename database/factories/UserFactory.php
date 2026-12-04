<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'username' => 'user'.fake()->unique()->numberBetween(1, 99999),
            'password' => 'a test passphrase 42',
        ];
    }
}
