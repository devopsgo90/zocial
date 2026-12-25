<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            SocialGraphSeeder::class,
            PostSeeder::class,
            CommentSeeder::class,
            GroupSeeder::class,
            MessageSeeder::class,
        ]);
    }
}
