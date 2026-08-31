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
        // Indexes to optimize population-at-risk aggregation per college & department
        Schema::table('students', function (Blueprint $table) {
            $table->index(['is_enrolled', 'college', 'department'], 'students_enrolled_college_dept_idx');
        });

        // Composite indexes for outbreak case analysis, attack rate calculation, and dashboard condition/severity distributions
        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->index(['is_outbreak_case', 'onset_date', 'college', 'department'], 'pmi_outbreak_onset_college_dept_idx');
            $table->index(['is_outbreak_case', 'medical_condition'], 'pmi_outbreak_condition_idx');
            $table->index(['is_outbreak_case', 'severity_level'], 'pmi_outbreak_severity_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_enrolled_college_dept_idx');
        });

        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->dropIndex('pmi_outbreak_onset_college_dept_idx');
            $table->dropIndex('pmi_outbreak_condition_idx');
            $table->dropIndex('pmi_outbreak_severity_idx');
        });
    }
};
