<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for patient-level analytics access: unmasked ID views, CSV
 * exports and drill-through opens that list patient rows. It stores who did
 * what with which filters, never names or full IDs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('role', 30)->nullable();
            $table->string('action', 40)->index(); // drill_through_opened | csv_exported | id_revealed
            $table->json('filters')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            // New table in the public schema: keep it away from the Supabase API.
            DB::statement('ALTER TABLE analytics_audit_logs ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_audit_logs');
    }
};
