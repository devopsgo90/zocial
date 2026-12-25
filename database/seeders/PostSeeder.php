<?php

namespace Database\Seeders;

use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;

class PostSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        // 500 posts across users
        for ($i = 0; $i < 500; $i++) {
            $user = $users->random();
            $type = ['text', 'text', 'text', 'photo', 'photo', 'video'][random_int(0, 5)];

            $post = Post::factory()->create([
                'user_id' => $user->id,
                'type' => $type,
                'created_at' => now()->subHours(random_int(0, 720)),
            ]);

            if ($type === 'photo') {
                Post::find($post->id)->media()->create([
                    'file_path' => 'posts/photos/demo-'.uniqid().'.jpg',
                    'file_type' => 'photo',
                    'mime_type' => 'image/jpeg',
                    'file_size' => random_int(50_000, 2_000_000),
                    'width' => 1200, 'height' => 800,
                ]);
            } elseif ($type === 'video') {
                Post::find($post->id)->media()->create([
                    'file_path' => 'posts/videos/demo-'.uniqid().'.mp4',
                    'file_type' => 'video',
                    'mime_type' => 'video/mp4',
                    'file_size' => random_int(5_000_000, 80_000_000),
                    'duration_seconds' => random_int(5, 120),
                ]);
            }

            // likes
            $likers = $users->except($user->id)->random(min(random_int(0, 15), $users->count() - 1));
            foreach ($likers as $liker) {
                Like::create([
                    'user_id' => $liker->id,
                    'likeable_id' => $post->id,
                    'likeable_type' => Post::class,
                ]);
            }
            $post->forceFill(['likes_count' => $likers->count()])->saveQuietly();
        }
    }
}
