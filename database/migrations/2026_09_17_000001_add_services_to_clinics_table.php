<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->json('services')->nullable()->after('accepts_appointments');
        });

        DB::table('clinics')->update([
            'services' => json_encode(['Cleaning', 'Pasta', 'General']),
        ]);
    }

    public function down(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->dropColumn('services');
        });
    }
};
