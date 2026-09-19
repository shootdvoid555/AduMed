<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every table currently carrying the string clinic_branch column. */
    private array $tables = [
        'inventory_items',
        'inventory_transactions',
        'dispensing_records',
        'dental_records',
        'clinic_staff',
        'clinic_availabilities',
        'student_appointments',
    ];

    /**
     * clinic_branch is inconsistent across environments/history: some rows
     * store the short code (e.g. 'ST'), most current data stores the full
     * clinics.name (e.g. 'ST Clinic'). Map both forms to clinics.name.
     */
    private array $codeToName = [
        'ST' => 'ST Clinic',
        'SV' => 'SV Clinic',
        'CS' => 'CS Clinic',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->foreignId('clinic_id')
                    ->nullable()
                    ->after('clinic_branch')
                    ->constrained('clinics')
                    ->nullOnDelete();
            });
        }

        $clinicIdsByName = DB::table('clinics')->pluck('id', 'name');

        foreach ($this->tables as $table) {
            // Direct match: clinic_branch already stores the full clinic name.
            foreach ($clinicIdsByName as $name => $id) {
                DB::table($table)->where('clinic_branch', $name)->update(['clinic_id' => $id]);
            }

            // Fallback: clinic_branch stores the short code instead.
            foreach ($this->codeToName as $code => $name) {
                if (! isset($clinicIdsByName[$name])) {
                    continue;
                }
                DB::table($table)->where('clinic_branch', $code)->update(['clinic_id' => $clinicIdsByName[$name]]);
            }
        }

        // clinic_branch is intentionally NOT dropped here — kept as a fallback
        // until controllers/frontend are migrated to clinic_id in a follow-up sprint.
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('clinic_id');
            });
        }
    }
};
