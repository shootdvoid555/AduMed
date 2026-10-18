<?php

use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Outbreak analytics star schema. Additive only: it creates new objects and
 * never touches an existing table. Rebuildable from the live tables with
 * `php artisan analytics:rebuild`.
 *
 * On Postgres the tables live in the `analytics` schema, which is NOT exposed
 * through the Supabase API: API roles lose all access and row level security
 * is enabled on every table (no policies, so default deny). Only the Laravel
 * backend connection reads it. SQLite (tests) uses an `analytics_` prefix.
 *
 * No names, full IDs or encrypted payloads are stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (T::usesSchema()) {
            DB::statement('CREATE SCHEMA IF NOT EXISTS '.T::SCHEMA);
        }

        Schema::create(T::table(T::DIM_DATE), function (Blueprint $table) {
            $table->unsignedInteger('date_key')->primary(); // yyyymmdd
            $table->date('date')->unique();
            $table->unsignedTinyInteger('day_of_week'); // 1 = Monday ... 7 = Sunday
            $table->unsignedTinyInteger('week');
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
        });

        Schema::create(T::table(T::DIM_AFFILIATION), function (Blueprint $table) {
            $table->id('affiliation_key');
            $table->string('patient_type', 10); // student | employee
            $table->string('unit_type', 12); // college | department | office
            $table->string('unit_name');
            // Replaceable later by Registrar / HR lists: refresh only overwrites
            // population while population_source is still 'registered accounts'.
            $table->unsignedInteger('population')->default(0);
            $table->string('population_source')->default('registered accounts');
            $table->timestamp('population_updated_at')->nullable();
            $table->unique(['patient_type', 'unit_type', 'unit_name'], 'dim_affiliation_unit_unique');
        });

        Schema::create(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->id('symptom_key');
            $table->string('name')->unique();
            $table->boolean('is_tracked')->default(true);
        });

        Schema::create(T::table(T::DIM_BRANCH), function (Blueprint $table) {
            $table->id('branch_key');
            $table->unsignedBigInteger('clinic_id')->nullable()->unique();
            $table->string('name');
        });

        Schema::create(T::table(T::DIM_STAFF), function (Blueprint $table) {
            $table->id('staff_key');
            $table->string('name')->unique();
            $table->string('role', 30)->nullable();
        });

        Schema::create(T::table(T::DIM_PATIENT), function (Blueprint $table) {
            $table->id('patient_key');
            $table->string('patient_type', 10);
            $table->string('masked_id', 40);
            $table->unique(['patient_type', 'masked_id'], 'dim_patient_masked_unique');
        });

        Schema::create(T::table(T::FACT_CONSULTATION), function (Blueprint $table) {
            // Equals student_appointments.id; one row per completed consultation.
            $table->unsignedBigInteger('consultation_id')->primary();
            $table->unsignedInteger('date_key');
            $table->timestamp('consulted_at');
            $table->unsignedBigInteger('branch_key')->nullable();
            $table->unsignedBigInteger('patient_key');
            $table->unsignedBigInteger('affiliation_key');
            $table->unsignedBigInteger('staff_key')->nullable(); // only when an attending staff is recorded
            $table->string('source', 10); // online | walk_in
            $table->boolean('has_infectious_symptom')->default(false);
            $table->boolean('is_case')->default(false);
            $table->boolean('is_follow_up')->default(false);
            $table->timestamp('refreshed_at');

            $table->foreign('date_key')->references('date_key')->on(T::table(T::DIM_DATE));
            $table->foreign('branch_key')->references('branch_key')->on(T::table(T::DIM_BRANCH));
            $table->foreign('patient_key')->references('patient_key')->on(T::table(T::DIM_PATIENT));
            $table->foreign('affiliation_key')->references('affiliation_key')->on(T::table(T::DIM_AFFILIATION));
            $table->foreign('staff_key')->references('staff_key')->on(T::table(T::DIM_STAFF));

            $table->index('date_key', 'fact_consultation_date_key_idx');
            $table->index('branch_key', 'fact_consultation_branch_key_idx');
            $table->index('affiliation_key', 'fact_consultation_affiliation_key_idx');
            $table->index('source', 'fact_consultation_source_idx');
            $table->index('is_case', 'fact_consultation_is_case_idx');
        });

        Schema::create(T::table(T::FACT_SYMPTOM), function (Blueprint $table) {
            $table->unsignedBigInteger('consultation_id');
            $table->unsignedBigInteger('symptom_key');
            $table->unsignedInteger('date_key'); // duplicated for fast filtering
            // Episode rule applied per symptom: the same patient with the same
            // symptom within the episode window is one case, not several.
            $table->boolean('is_case')->default(false);

            $table->primary(['consultation_id', 'symptom_key']);
            $table->foreign('consultation_id')->references('consultation_id')->on(T::table(T::FACT_CONSULTATION))->cascadeOnDelete();
            $table->foreign('symptom_key')->references('symptom_key')->on(T::table(T::DIM_SYMPTOM));
            $table->foreign('date_key')->references('date_key')->on(T::table(T::DIM_DATE));

            $table->index('symptom_key', 'fact_symptom_symptom_key_idx');
            $table->index('date_key', 'fact_symptom_date_key_idx');
            $table->index('is_case', 'fact_symptom_is_case_idx');
        });

        // Tracks seeded demo rows so they can be removed without a new column on
        // any live table.
        Schema::create(T::table(T::TEST_DATA_REGISTRY), function (Blueprint $table) {
            $table->id();
            $table->string('entity', 30); // student | employee | appointment | college | department
            $table->string('entity_key', 40);
            $table->timestamp('created_at')->nullable();
            $table->unique(['entity', 'entity_key'], 'test_data_registry_unique');
        });

        if (T::usesSchema()) {
            $this->lockDownPostgres();
        }
    }

    public function down(): void
    {
        foreach (T::ALL as $name) {
            Schema::dropIfExists(T::table($name));
        }

        if (T::usesSchema()) {
            DB::statement('DROP SCHEMA IF EXISTS '.T::SCHEMA);
        }
    }

    /**
     * Keep the schema out of the Supabase API: no API-role access and RLS on
     * every table. The roles only exist on Supabase, so guard for plain Postgres.
     */
    private function lockDownPostgres(): void
    {
        foreach (T::ALL as $name) {
            DB::statement('ALTER TABLE '.T::table($name).' ENABLE ROW LEVEL SECURITY');
        }

        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE r text;
            BEGIN
                FOREACH r IN ARRAY ARRAY['anon', 'authenticated', 'service_role'] LOOP
                    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = r) THEN
                        EXECUTE format('REVOKE ALL ON SCHEMA analytics FROM %I', r);
                        EXECUTE format('REVOKE ALL ON ALL TABLES IN SCHEMA analytics FROM %I', r);
                        EXECUTE format('REVOKE ALL ON ALL SEQUENCES IN SCHEMA analytics FROM %I', r);
                    END IF;
                END LOOP;
            END $$;
        SQL);
    }
};
