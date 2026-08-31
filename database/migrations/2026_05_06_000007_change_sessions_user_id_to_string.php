<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Postgres requires USING for type change; cast existing bigint values to text.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sessions ALTER COLUMN user_id TYPE varchar(64) USING user_id::varchar');
        }
    }

    public function down(): void
    {
        // String -> bigint reversal would fail for student-number rows; null them out first.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("UPDATE sessions SET user_id = NULL WHERE user_id !~ '^\\d+$'");
            DB::statement("ALTER TABLE sessions ALTER COLUMN user_id TYPE bigint USING NULLIF(user_id, '')::bigint");
        }
    }
};
