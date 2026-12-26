<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Like> */
class LikeFactory extends Factory
{
    protected $model = Like::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'likeable_type' => Post::class,
            'likeable_id' => Post::factory(),
        ];
    }

    public function forComment(Comment $comment): static
    {
        return $this->state(fn () => ['likeable_type' => Comment::class, 'likeable_id' => $comment->id]);
    }

    public function forPost(Post $post): static
    {
        return $this->state(fn () => ['likeable_type' => Post::class, 'likeable_id' => $post->id]);
    }
}
