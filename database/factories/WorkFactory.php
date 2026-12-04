<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class WorkFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999);

        return [
            'id' => sprintf('W%03d', $n),
            'title' => "Work $n",
            'slug' => "work-$n",
            'client' => '',
            'year' => '',
            'info' => '',
            'result' => '',
            'cover' => 'assets/figma/banner.webp',
            'featured' => false,
            'status' => 'Visible',
            'sort' => $n,
            'updated_by' => 'tester',
        ];
    }
}
