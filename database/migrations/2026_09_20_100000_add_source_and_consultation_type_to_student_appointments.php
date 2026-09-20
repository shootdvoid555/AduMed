<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('appointment_type');
            $table->string('consultation_type', 50)->nullable()->after('source');
        });

        DB::table('student_appointments')->whereNotNull('scheduled_at')->update(['source' => 'online']);
        DB::table('student_appointments')->whereNull('scheduled_at')->update(['source' => 'walk_in']);
    }

    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropColumn(['source', 'consultation_type']);
        });
    }
};
