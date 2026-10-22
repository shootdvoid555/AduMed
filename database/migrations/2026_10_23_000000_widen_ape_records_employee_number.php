<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ape_records.employee_number was created as unsignedInteger (max
 * 2,147,483,647), while employees.employee_number is unsignedBigInteger and
 * every other dependent table (patient_medical_infos, student_appointments,
 * dispensing_records, dental_records) correctly uses unsignedBigInteger for
 * this column. Real 10-digit employee numbers (e.g. 9900000001) exceed the
 * int4 range, so any query binding one against this column — e.g. the
 * APE compliance listing's per-page lookup — fails at the database level
 * with "value ... is out of range for type integer", a 500 for the whole
 * page rather than just the affected row. Widening is a safe, non-lossy
 * change (every existing value already fits in a bigint).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ape_records', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_number')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('ape_records', function (Blueprint $table) {
            $table->unsignedInteger('employee_number')->nullable()->change();
        });
    }
};
