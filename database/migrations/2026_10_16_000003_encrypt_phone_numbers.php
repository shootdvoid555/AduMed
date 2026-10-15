<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tables carrying a `phone` column covered by this migration. All three
     * are plain `character varying` today (see
     * 2026_09_06_162024_add_email_and_phone_to_students_table.php,
     * 2026_09_06_162024_add_phone_to_users_table.php,
     * 2026_09_12_000001_create_employees_table.php).
     *
     * @var list<string>
     */
    private const TABLES = ['users', 'students', 'employees'];

    /**
     * Encrypts `phone` at rest on users/students/employees via
     * App\Casts\EncryptedPhoneCast. Unlike email, no lookup hash sidecar is
     * needed — phone carries no DB unique constraint, no Rule::unique
     * check, and is never searched or sorted anywhere in the codebase
     * (confirmed by audit before this migration was written).
     *
     * Widening to `text` is required even though phone numbers are short:
     * the encrypted-cast ciphertext for a 32-character input (the longest
     * phone value the validation rules allow, see
     * StorePatientRegistrationRequest/UpdatePatientContactRequest/
     * ProfileUpdateRequest's `max:32` rule) is 256 bytes, one over the
     * default varchar(255) — confirmed by measuring Crypt::encrypt() output
     * directly rather than assuming it fits.
     *
     * Follows the same skeleton as
     * 2026_10_15_000000_encrypt_email_and_add_lookup_hash.php: schema-state
     * classification (ambiguous states throw, never guessed) → content
     * verification before trusting an "already converted" skip → preflight
     * every row before any write → widen the column → backfill from the
     * preflight-validated values → re-verify every row. Nothing here logs
     * or throws with phone content — only table names and row ids.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            $this->convertTable($table);
        }
    }

    private function convertTable(string $table): void
    {
        $phoneType = collect(DB::select(
            'SELECT data_type FROM information_schema.columns WHERE table_name = ? AND column_name = ?',
            [$table, 'phone']
        ))->first()?->data_type;

        $state = match ($phoneType) {
            'character varying' => 'pre_migration',
            'text' => 'already_converted',
            default => throw new RuntimeException(
                "{$table}.phone: unrecognized type '{$phoneType}', matching neither the pre- nor post-migration shape. "
                .'Refusing to proceed automatically — inspect this table manually.'
            ),
        };

        if ($state === 'already_converted') {
            $this->assertAlreadyConverted($table);

            return;
        }

        $primaryKey = $this->primaryKeyColumn($table);

        $rows = DB::table($table)->select(["{$primaryKey} as id", 'phone'])->orderBy($primaryKey)->get();

        // Preflight: any string or null is a valid pre-migration phone
        // value. Empty string normalizes to null here, matching
        // EncryptedPhoneCast::set() — phone is nullable on all three
        // tables (unlike email's users.email, which is NOT NULL and keeps
        // '' as encrypted-empty-string rather than null), so no per-table
        // conditional is needed here.
        $validated = [];

        foreach ($rows as $row) {
            $validated[$row->id] = $row->phone === '' ? null : $row->phone;
        }

        // Schema change — only reached once every row above is captured.
        DB::statement("ALTER TABLE {$table} ALTER COLUMN phone TYPE text");

        foreach ($validated as $id => $phone) {
            DB::table($table)->where($primaryKey, $id)->update([
                'phone' => $phone === null ? null : Crypt::encryptString($phone),
            ]);
        }

        // Verify every row decrypts before this method can return successfully.
        $verifiedRows = 0;

        foreach (DB::table($table)->select(["{$primaryKey} as id", 'phone'])->get() as $row) {
            if ($row->phone !== null) {
                try {
                    Crypt::decryptString($row->phone);
                } catch (DecryptException) {
                    throw new RuntimeException(
                        "{$table}.id={$row->id}: verification failed to decrypt phone. Aborting — nothing will be committed."
                    );
                }
            }

            $verifiedRows++;
        }

        if ($verifiedRows !== count($validated)) {
            throw new RuntimeException(
                "{$table}: verification row-count mismatch: {$verifiedRows} verified vs ".count($validated).' expected. Aborting.'
            );
        }
    }

    /**
     * Confirms every non-null phone value genuinely decrypts before letting
     * the migration skip as a no-op. Column type alone (text) is
     * consistent with "already converted" and equally consistent with
     * "someone widened the column without encrypting it" — this is the
     * check that tells the two apart.
     */
    private function assertAlreadyConverted(string $table): void
    {
        $primaryKey = $this->primaryKeyColumn($table);

        foreach (DB::table($table)->select(["{$primaryKey} as id", 'phone'])->get() as $row) {
            if ($row->phone === null) {
                continue;
            }

            try {
                Crypt::decryptString($row->phone);
            } catch (DecryptException) {
                throw new RuntimeException(
                    "{$table}.id={$row->id}: phone has the post-migration column type but its content does not decrypt. "
                    .'Refusing to skip or convert automatically. Inspect this row manually.'
                );
            }
        }
    }

    private function primaryKeyColumn(string $table): string
    {
        return match ($table) {
            'users' => 'id',
            'students' => 'student_number',
            'employees' => 'employee_number',
        };
    }

    /**
     * Deliberately not reversible — same rationale as every other
     * encryption migration in this codebase. Recovery after this has
     * shipped is restoring users/students/employees from the verified
     * pre-deployment backup, not `artisan migrate:rollback`.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'This migration is not reversible. Restore users/students/employees from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
