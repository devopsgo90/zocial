<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;

class MessageSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();
        $pairs = collect();

        // 20 private threads
        for ($i = 0; $i < 20; $i++) {
            [$a, $b] = $users->random(2)->all();
            $key = min($a->id, $b->id).'-'.max($a->id, $b->id);
            if ($pairs->contains($key)) {
                continue;
            }
            $pairs->push($key);

            $conversation = Conversation::oneToOne($a, $b);
            $senders = [$a, $b];
            $at = now()->subDays(random_int(1, 14));

            foreach (range(1, random_int(3, 10)) as $n) {
                $at = $at->addMinutes(random_int(1, 90));
                Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id' => $senders[$n % 2]->id,
                    'body' => fake()->sentence(random_int(4, 14)),
                    'created_at' => $at,
                ]);
                $conversation->forceFill(['last_message_at' => $at])->saveQuietly();
            }
        }
    }
}
