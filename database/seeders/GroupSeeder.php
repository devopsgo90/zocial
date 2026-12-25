<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;

class GroupSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        foreach (range(1, 12) as $i) {
            $group = Group::factory()->create(['creator_id' => $users->random()->id]);

            $group->members()->attach($group->creator_id, [
                'role' => Group::ROLE_OWNER, 'status' => 'approved', 'joined_at' => now(),
            ]);

            $members = $users->except($group->creator_id)->random(random_int(5, 25));
            $group->members()->attach(
                $members->pluck('id'),
                ['status' => 'approved', 'joined_at' => now()],
            );

            // one admin among members
            if ($members->isNotEmpty()) {
                $group->members()->updateExistingPivot($members->random()->id, ['role' => Group::ROLE_ADMIN]);
            }

            $group->forceFill(['members_count' => $members->count() + 1])->saveQuietly();

            // group posts
            foreach ($members->random(min(5, $members->count())) as $author) {
                Post::factory()->create([
                    'user_id' => $author->id,
                    'group_id' => $group->id,
                    'visibility' => 'public',
                    'created_at' => now()->subHours(random_int(0, 400)),
                ]);
            }
        }
    }
}
