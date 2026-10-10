<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * DevTestUsersSeeder is intentionally not called here — it truncates real
     * patient/clinical data, so it must be run explicitly
     * (`php artisan db:seed --class=DevTestUsersSeeder`) on local/testing only.
     */
    public function run(): void
    {
        $this->call(ClinicStaffSeeder::class);
        $this->call(SettingsSeeder::class);
        $this->call(InventoryItemSeeder::class);
    }
}
