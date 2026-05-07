<?php

namespace Database\Seeders;

use Database\Seeders\StudentSeeder;
use Database\Seeders\ClinicStaffSeeder;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call(StudentSeeder::class);
        $this->call(PatientMedicalInfoSeeder::class);
        $this->call(ClinicStaffSeeder::class);
        $this->call(InventoryItemSeeder::class);
    }
}
