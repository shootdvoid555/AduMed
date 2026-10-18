<?php

namespace App\Support\Analytics;

use Illuminate\Support\Facades\DB;

/**
 * Resolves analytics table names for the active database driver.
 *
 * Postgres (Supabase) uses a real `analytics` schema that is kept out of the
 * public API. SQLite (the test database) has no schemas, so the same tables
 * get an `analytics_` prefix instead. Always go through table() so queries
 * and migrations stay in sync.
 */
final class AnalyticsTables
{
    public const SCHEMA = 'analytics';

    public const DIM_DATE = 'dim_date';

    public const DIM_AFFILIATION = 'dim_affiliation';

    public const DIM_SYMPTOM = 'dim_symptom';

    public const DIM_BRANCH = 'dim_branch';

    public const DIM_STAFF = 'dim_staff';

    public const DIM_PATIENT = 'dim_patient';

    public const FACT_CONSULTATION = 'fact_consultation';

    public const FACT_SYMPTOM = 'fact_consultation_symptom';

    public const TEST_DATA_REGISTRY = 'test_data_registry';

    public const ALL = [
        self::FACT_SYMPTOM,
        self::FACT_CONSULTATION,
        self::TEST_DATA_REGISTRY,
        self::DIM_PATIENT,
        self::DIM_STAFF,
        self::DIM_BRANCH,
        self::DIM_SYMPTOM,
        self::DIM_AFFILIATION,
        self::DIM_DATE,
    ];

    public static function usesSchema(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    public static function table(string $name): string
    {
        return self::usesSchema() ? self::SCHEMA.'.'.$name : self::SCHEMA.'_'.$name;
    }
}
