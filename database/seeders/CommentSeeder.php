<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;

class CommentSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();
        $posts = Post::with('user')->get();

        foreach ($posts as $post) {
            $commentCount = random_int(0, 6);
            $made = collect();

            for ($i = 0; $i < $commentCount; $i++) {
                $author = $users->except($post->user_id)->random();
                $comment = Comment::create([
                    'post_id' => $post->id,
                    'user_id' => $author->id,
                    'body' => fake()->sentence(random_int(4, 12)),
                    'created_at' => $post->created_at->addMinutes(random_int(1, 2880)),
                ]);
                $made->push($comment);

                // 30% chance of one reply
                if (random_int(1, 100) <= 30) {
                    Comment::create([
                        'post_id' => $post->id,
                        'user_id' => $users->except($comment->user_id)->random()->id,
                        'parent_id' => $comment->id,
                        'body' => fake()->sentence(random_int(3, 8)),
                        'created_at' => $comment->created_at->addMinutes(random_int(2, 600)),
                    ]);
                }

                // comment likes
                foreach ($users->except($comment->user_id)->random(min(random_int(0, 5), $users->count() - 1)) as $liker) {
                    Like::create([
                        'user_id' => $liker->id,
                        'likeable_id' => $comment->id,
                        'likeable_type' => Comment::class,
                    ]);
                }
                $comment->forceFill(['likes_count' => $comment->likes()->count()])->saveQuietly();
            }

            $post->forceFill([
                'comments_count' => $made->count() + Comment::where('post_id', $post->id)->whereNotNull('parent_id')->count(),
            ])->saveQuietly();
        }
    }
}
