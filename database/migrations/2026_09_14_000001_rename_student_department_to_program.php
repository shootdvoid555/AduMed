<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student takes a program; a department is where an employee works. The two
 * were both stored as "department", which left the clinic reading a student's
 * course of study under an employee's label — and the API already had to
 * translate, exposing students.department as "program".
 *
 * students.student_assistant_department is deliberately left alone: that one is
 * a work posting, so it really is a department even though it sits on a student.
 *
 * Postgres carries indexes across a column rename, so
 * students_enrolled_college_dept_idx and pmi_outbreak_onset_college_dept_idx
 * follow automatically and are not rebuilt here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('department', 'program');
        });

        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->renameColumn('department', 'program');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('program', 'department');
        });

        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->renameColumn('program', 'department');
        });
    }
};
