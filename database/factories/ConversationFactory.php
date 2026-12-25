<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function definition(): array
    {
        return [
            'type' => Conversation::TYPE_PRIVATE,
            'last_message_at' => now(),
        ];
    }

    public function betweenUsers(): static
    {
        return $this->after(function (Conversation $c) {
            $users = User::inRandomOrder()->limit(2)->pluck('id');
            if ($users->count() < 2) {
                $users = User::factory()->count(2)->create()->pluck('id');
            }
            $c->members()->attach($users, ['joined_at' => now()]);
        });
    }
}
