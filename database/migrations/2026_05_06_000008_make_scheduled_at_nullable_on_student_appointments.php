<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_appointments ALTER COLUMN scheduled_at DROP NOT NULL');
        } else {
            Schema::table('student_appointments', function (Blueprint $table) {
                $table->timestamp('scheduled_at')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_appointments ALTER COLUMN scheduled_at SET NOT NULL');
        } else {
            Schema::table('student_appointments', function (Blueprint $table) {
                $table->timestamp('scheduled_at')->nullable(false)->change();
            });
        }
    }
};
