<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserSettings;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Deterministic demo accounts (password: password)
        $demo = [
            ['name' => 'Alex Kumar', 'username' => 'alexk', 'email' => 'alex@zocial.test'],
            ['name' => 'Mia Chen', 'username' => 'miac', 'email' => 'mia@zocial.test'],
            ['name' => 'Jordan Lee', 'username' => 'jordanl', 'email' => 'jordan@zocial.test'],
        ];

        foreach ($demo as $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                $data + ['password' => 'password', 'email_verified_at' => now()],
            );
            UserSettings::firstOrCreate(['user_id' => $user->id]);
        }

        if (User::count() < 50) {
            User::factory()->count(50 - User::count())->create()
                ->each(fn (User $u) => UserSettings::firstOrCreate(['user_id' => $u->id]));
        }
    }
}
