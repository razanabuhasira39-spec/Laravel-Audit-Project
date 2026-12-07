<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    // protected $model = Post::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        $title = fake()->sentence();
        $slug = str($title)->slug()->toString();

        return [
            'user_id' => User::factory(),
            'category_id' => Category::factory()->for(User::factory()),
            'title' => $title,
            'content' => fake()->paragraph(6),
            'status' => fake()->boolean(),
            'slug' => $slug,
            'image' => null,
        ];
    }
}
