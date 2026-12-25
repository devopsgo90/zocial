<?php

namespace Database\Seeders;

use App\Models\Follow;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Seeder;

class SocialGraphSeeder extends Seeder
{
    public function run(): void
    {
        $ids = User::pluck('id');

        foreach ($ids as $uid) {
            $others = $ids->reject(fn ($id) => $id === $uid)->values();
            if ($others->isEmpty()) {
                continue;
            }

            // ~8 accepted friends each (canonical sender<receiver row)
            $friendIds = $others->random(min(8, $others->count()));
            foreach ($friendIds as $fid) {
                Friendship::firstOrCreate(
                    ['sender_id' => min($uid, $fid), 'receiver_id' => max($uid, $fid)],
                    [
                        'status' => Friendship::STATUS_ACCEPTED,
                        'accepted_at' => now()->subDays(random_int(1, 60)),
                    ],
                );
            }

            // 2 pending incoming requests
            $leftovers = $others->reject(fn ($id) => $friendIds->contains($id))->values();
            $pendingIds = $leftovers->random(min(2, $leftovers->count()));
            foreach ($pendingIds as $pid) {
                Friendship::firstOrCreate(
                    ['sender_id' => min($uid, $pid), 'receiver_id' => max($uid, $pid)],
                    ['status' => Friendship::STATUS_PENDING],
                );
            }

            // ~12 following (anyone not a friend)
            $followPool = $leftovers->reject(fn ($id) => $pendingIds->contains($id))->values();
            foreach ($followPool->random(min(12, $followPool->count())) as $followId) {
                Follow::firstOrCreate(['follower_id' => $uid, 'following_id' => $followId]);
            }
        }
    }
}
