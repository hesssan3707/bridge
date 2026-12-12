<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Ensure the admin exists; repeated seeding leaves the existing row untouched.
        User::firstOrCreate(
            ['email' => 'admin@trading.local'],
            [
                'name' => 'Admin User',
                'username' => 'admin@trading.local',
                'email_verified_at' => now(),
                'password' => Hash::make('admin123'),
                'is_active' => true,
                'activated_at' => now(),
                'role' => 'admin',
            ]
        );

        echo "Admin user ensured:\n";
        echo "Email: admin@trading.local\n";
        echo "\n";

        $hessanSeedPassword = config('app.hessan_seed_password');

        if (
            app()->environment('local')
            && is_string($hessanSeedPassword)
            && $hessanSeedPassword !== ''
        ) {
            User::firstOrCreate(
                ['email' => 'hesssan3506@gmail.com'],
                [
                    'name' => 'hesssan3506@gmail.com',
                    'username' => 'hesssan3506@gmail.com',
                    'email_verified_at' => now(),
                    'password' => Hash::make($hessanSeedPassword),
                    'is_active' => true,
                    'activated_at' => now(),
                    'role' => 'user',
                ]
            );

            echo "Local strict-mode settings user ensured.\n";
        } elseif (app()->environment('local')) {
            echo "Skipped hesssan3506@gmail.com; set HESSAN_SEED_PASSWORD in .env.\n";
        } else {
            echo "Skipped hesssan3506@gmail.com outside the local environment.\n";
        }
    }
}
