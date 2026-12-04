<?php

namespace Database\Factories;

use App\Models\Work;
use Illuminate\Database\Eloquent\Factories\Factory;

class GalleryImageFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999);

        return ['id' => sprintf('G%03d', $n), 'work_id' => Work::factory(), 'image' => 'assets/images/sofa.webp', 'width' => 'Wide', 'sort' => 1];
    }
}
