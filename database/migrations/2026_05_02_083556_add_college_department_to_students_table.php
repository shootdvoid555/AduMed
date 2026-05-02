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
        Schema::table('students', function (Blueprint $table) {
            $table->string('college')->nullable()->after('student_number');
            $table->string('department')->nullable()->after('college');
            $table->integer('population_size')->default(0)->after('department'); // Population size for attack rate calculation
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['college', 'department', 'population_size']);
        });
    }
};
