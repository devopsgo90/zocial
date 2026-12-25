<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    protected $model = Group::class;

    public function definition(): array
    {
        $name = fake()->words(2, true).' '.fake()->randomElement(['Hub', 'Zone', 'Club', 'Community', 'Space']);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(10),
            'privacy' => fake()->boolean(70) ? 'public' : 'private',
            'creator_id' => User::factory(),
        ];
    }
}
