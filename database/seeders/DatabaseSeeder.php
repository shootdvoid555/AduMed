<?php

namespace Database\Seeders;

use Database\Seeders\DevTestUsersSeeder;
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
        $this->call(DevTestUsersSeeder::class);
        $this->call(ClinicStaffSeeder::class);
        $this->call(SettingsSeeder::class);
        $this->call(InventoryItemSeeder::class);
    }
}
