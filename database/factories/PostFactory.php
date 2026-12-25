<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'text',
            'content' => fake()->sentence(12),
            'visibility' => fake()->randomElement(['public', 'public', 'public', 'friends', 'private']),
        ];
    }

    public function withPhotos(int $count = 2): static
    {
        return $this->state(fn () => ['type' => 'photo'])->afterCreating(function (Post $post) use ($count) {
            for ($i = 0; $i < $count; $i++) {
                $post->media()->create([
                    'file_path' => 'posts/photos/fake-'.fake()->uuid().'.jpg',
                    'file_type' => 'photo',
                    'mime_type' => 'image/jpeg',
                    'file_size' => fake()->numberBetween(50_000, 3_000_000),
                    'width' => 1200, 'height' => 800,
                    'sort_order' => $i,
                ]);
            }
        });
    }
}
