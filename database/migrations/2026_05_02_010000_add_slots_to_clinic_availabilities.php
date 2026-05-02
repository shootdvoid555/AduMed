<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('clinic_availabilities') && ! Schema::hasColumn('clinic_availabilities', 'slots')) {
            Schema::table('clinic_availabilities', function (Blueprint $table) {
                $table->json('slots')->nullable()->after('is_open');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clinic_availabilities') && Schema::hasColumn('clinic_availabilities', 'slots')) {
            Schema::table('clinic_availabilities', function (Blueprint $table) {
                $table->dropColumn('slots');
            });
        }
    }
};
