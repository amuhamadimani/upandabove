<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class MediaFactory extends Factory
{
    public function definition(): array
    {
        $id = bin2hex(random_bytes(8));

        return [
            'id' => $id, 'kind' => 'work', 'mime' => 'image/webp', 'original_name' => 'picture.webp',
            'bytes' => 1000, 'width' => 100, 'height' => 100, 'path' => "media/$id.webp",
        ];
    }
}
