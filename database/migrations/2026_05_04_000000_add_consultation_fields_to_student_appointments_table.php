<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            // Add consultation-related columns if they don't exist
            if (!Schema::hasColumn('student_appointments', 'appointment_date')) {
                $table->dateTime('appointment_date')->nullable()->after('scheduled_at');
            }
            
            if (!Schema::hasColumn('student_appointments', 'chief_complaint')) {
                $table->string('chief_complaint', 500)->nullable()->after('reason');
            }
            
            if (!Schema::hasColumn('student_appointments', 'additional_notes')) {
                $table->text('additional_notes')->nullable()->after('chief_complaint');
            }
            
            if (!Schema::hasColumn('student_appointments', 'consultation_vitals')) {
                $table->json('consultation_vitals')->nullable()->after('additional_notes');
            }
            
            if (!Schema::hasColumn('student_appointments', 'consultation_symptoms')) {
                $table->json('consultation_symptoms')->nullable()->after('consultation_vitals');
            }
            
            if (!Schema::hasColumn('student_appointments', 'follow_up_plan')) {
                $table->json('follow_up_plan')->nullable()->after('consultation_symptoms');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropColumnIfExists([
                'appointment_date',
                'chief_complaint',
                'additional_notes',
                'consultation_vitals',
                'consultation_symptoms',
                'follow_up_plan',
            ]);
        });
    }
};
