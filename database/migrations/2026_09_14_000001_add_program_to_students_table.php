<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's academic affiliation is three levels deep:
 *
 *   College of Engineering  ->  Civil Engineering  ->  BS Civil Engineering
 *   college                     department             program
 *
 * Only the first two were stored, so the course of study a nurse actually
 * wants on the triage card had nowhere to live. Add the third.
 *
 * department keeps its meaning and its data — it is the academic department
 * for a student and the workplace for an employee. All three stay nullable:
 * not every college has a department layer, and staff registering a walk-in
 * at the counter will often know none of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('program')->nullable()->after('department');
        });

        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->string('program')->nullable()->after('department');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('program');
        });

        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->dropColumn('program');
        });
    }
};
