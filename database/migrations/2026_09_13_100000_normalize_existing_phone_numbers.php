<?php

use App\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rewrite every stored phone number through PhoneNumber::normalize() so the
     * columns match what PhoneNumberCast now enforces on write.
     *
     * Rows that fail to parse are left as-is and logged rather than nulled: a
     * typo'd number is still the clinic's only contact detail for that patient,
     * and destroying it in a migration is unrecoverable.
     */
    public function up(): void
    {
        $tables = [
            'students' => 'student_number',
            'employees' => 'employee_number',
            'users' => 'id',
        ];

        foreach ($tables as $table => $key) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'phone')) {
                continue;
            }

            $unparseable = [];

            DB::table($table)
                ->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->orderBy($key)
                ->chunkById(500, function ($rows) use ($table, $key, &$unparseable): void {
                    foreach ($rows as $row) {
                        $normalized = PhoneNumber::normalize($row->phone);

                        if ($normalized === null) {
                            $unparseable[] = $row->{$key};

                            continue;
                        }

                        if ($normalized !== $row->phone) {
                            DB::table($table)->where($key, $row->{$key})->update(['phone' => $normalized]);
                        }
                    }
                }, $key);

            if ($unparseable !== []) {
                Log::warning('Phone backfill: left unparseable numbers untouched.', [
                    'table' => $table,
                    'count' => count($unparseable),
                    'keys' => $unparseable,
                ]);
            }
        }
    }

    /**
     * Irreversible by design — the original formatting is not recoverable, and
     * normalized numbers are valid input everywhere the old ones were.
     */
    public function down(): void
    {
        //
    }
};
