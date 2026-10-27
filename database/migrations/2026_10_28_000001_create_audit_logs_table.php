<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();   // null = system (scheduler)
            $table->string('role', 30)->nullable();
            $table->unsignedBigInteger('clinic_id')->nullable()->index(); // actor's clinic, or the subject's clinic when known
            $table->string('action', 60)->index();                        // see AuditLog action catalog
            $table->string('subject_type', 40)->nullable();               // e.g. appointment, inventory_item, clinic_staff
            $table->string('subject_id', 40)->nullable();
            $table->json('changes')->nullable();                          // never clinical content, passwords or emails
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['subject_type', 'subject_id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            // Keep it away from the Supabase API, same as analytics_audit_logs.
            DB::statement('ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
