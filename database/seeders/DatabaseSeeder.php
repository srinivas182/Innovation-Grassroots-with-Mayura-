<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesSeeder::class);
        $this->call(FoundationTrackSeeder::class);
        $this->call(AngelAcademySeeder::class);
        $this->call(StarterCoursesSeeder::class);
        $this->call(LegalPagesSeeder::class);
        $this->call(FundingProgrammesSeeder::class);

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
