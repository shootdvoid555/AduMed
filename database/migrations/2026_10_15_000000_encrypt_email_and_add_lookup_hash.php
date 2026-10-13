<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables carrying an `email` column covered by this migration, mapped to
     * the Postgres type that column has before conversion, and whether NULL
     * is a legal value for it. All three are plain `character varying`
     * today (see 0001_01_01_000000_create_users_table.php,
     * 2026_09_06_162024_add_email_and_phone_to_students_table.php,
     * 2026_09_12_000001_create_employees_table.php); only `users.email` is
     * NOT NULL — a blank value there can only ever have been stored as `''`,
     * never NULL, so that's the one table where an empty string can't be
     * normalized to NULL on conversion (see the preflight step below).
     *
     * @var array<string, array{pre_type: string, nullable: bool}>
     */
    private const TABLES = [
        'users' => ['pre_type' => 'character varying', 'nullable' => false],
        'students' => ['pre_type' => 'character varying', 'nullable' => true],
        'employees' => ['pre_type' => 'character varying', 'nullable' => true],
    ];

    /**
     * Only `users.email` carries a database-level unique constraint today
     * (the other two are nullable with no DB constraint — uniqueness there
     * is app-enforced, cross-table, against both students and employees
     * together, which a single-table DB constraint can't express anyway).
     * Encrypting `email` makes that constraint meaningless — ciphertext uses
     * a random IV per call, so two encryptions of the same address are never
     * equal — so it has to move to `email_hash`, the only column where
     * "same address" is still a meaningful, checkable equality.
     */
    private const UNIQUE_EMAIL_INDEX = 'users_email_unique';

    private const UNIQUE_EMAIL_HASH_INDEX = 'users_email_hash_unique';

    /**
     * Encrypts `email` at rest on users/students/employees and adds
     * `email_hash` — a deterministic HMAC-SHA256 of the trimmed (not
     * lowercased — see App\Support\EmailHash) address, keyed with APP_KEY —
     * for every place that needs an exact-match lookup or a uniqueness
     * check going forward (login, registration dedupe, password-reset
     * lookup; see App\Casts\EmailCast, App\Support\EmailHash).
     *
     * Follows the same skeleton as
     * 2026_10_14_000000_encrypt_student_appointments_clinical_fields.php:
     * schema-state classification (with an explicit ambiguous/ throw
     * branch, never a guess) → content verification before trusting an
     * "already converted" skip → preflight every row before any write →
     * widen the column → backfill from the preflight-validated values →
     * re-verify every row → never log or throw with email content, only
     * table names and row ids.
     */
    public function up(): void
    {
        // email_hash is a plain, cross-database ADD COLUMN — EmailCast::set()
        // needs it to exist on every connection (including the SQLite one
        // RefreshDatabase uses for tests), not only Postgres. Everything
        // after this loop (ALTER COLUMN TYPE, the content backfill, moving
        // the unique constraint) is genuinely Postgres-only: those are raw
        // Postgres DDL statements, and SQLite already stores `email` as
        // untyped text regardless of declared type, so new rows there are
        // encrypted correctly by the cast with no conversion needed.
        foreach (self::TABLES as $table => $config) {
            if (! Schema::hasColumn($table, 'email_hash')) {
                Schema::table($table, function ($blueprint) {
                    $blueprint->string('email_hash', 64)->nullable();
                });
            }
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table => $config) {
            $this->convertTable($table, $config['pre_type'], $config['nullable']);
        }
    }

    private function convertTable(string $table, string $preType, bool $nullable): void
    {
        $state = $this->classifyTableState($table, $preType);

        if ($state === 'already_converted') {
            $this->assertAlreadyConverted($table);

            return;
        }

        // $state === 'pre_migration' falls through to the normal convert path.
        $rows = DB::table($table)->select([$this->primaryKeyColumn($table).' as id', 'email'])
            ->orderBy($this->primaryKeyColumn($table))
            ->get();

        // Preflight: any string or null is a valid pre-migration email value
        // — nothing to validate beyond what the column already guarantees —
        // but every row is still read and held before any write happens, so
        // conversion encrypts exactly what preflight saw, not a fresh read.
        //
        // Empty string is normalized to null here, matching EmailCast::set(),
        // so a legacy blank-string row ends up with the same on-disk shape
        // (email IS NULL, not ciphertext-of-"") that writing the same value
        // through the model would produce today — except on a NOT NULL
        // column (users.email), where NULL isn't a legal value and '' is
        // kept as-is; it's just encrypted verbatim like any other string.
        $validated = [];

        foreach ($rows as $row) {
            $validated[$row->id] = ($nullable && $row->email === '') ? null : $row->email;
        }

        // Schema change — only reached once every row above is captured.
        // email_hash itself was already added (or already existed) in up(),
        // before this method runs.
        DB::statement("ALTER TABLE {$table} ALTER COLUMN email TYPE text");

        if ($table === 'users') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS '.self::UNIQUE_EMAIL_INDEX);
        }

        // Convert using the preflight-validated values, not a re-read.
        foreach ($validated as $id => $email) {
            DB::table($table)->where($this->primaryKeyColumn($table), $id)->update([
                'email' => $email === null ? null : Crypt::encryptString($email),
                'email_hash' => $this->hash($email),
            ]);
        }

        if ($table === 'users') {
            DB::statement('CREATE UNIQUE INDEX '.self::UNIQUE_EMAIL_HASH_INDEX.' ON users (email_hash)');
        }

        // Verify every row decrypts and its hash matches a fresh recompute
        // before this method can return successfully.
        $verifiedRows = 0;

        foreach (DB::table($table)->select([$this->primaryKeyColumn($table).' as id', 'email', 'email_hash'])->get() as $row) {
            if ($row->email !== null) {
                try {
                    $decrypted = Crypt::decryptString($row->email);
                } catch (DecryptException) {
                    throw new \RuntimeException(
                        "{$table}.id={$row->id}: verification failed to decrypt email. Aborting — nothing will be committed."
                    );
                }

                if ($this->hash($decrypted) !== $row->email_hash) {
                    throw new \RuntimeException(
                        "{$table}.id={$row->id}: email_hash does not match the decrypted email. Aborting."
                    );
                }
            } elseif ($row->email_hash !== null) {
                throw new \RuntimeException(
                    "{$table}.id={$row->id}: email is null but email_hash is not. Aborting."
                );
            }

            $verifiedRows++;
        }

        if ($verifiedRows !== count($validated)) {
            throw new \RuntimeException(
                "{$table}: verification row-count mismatch: {$verifiedRows} verified vs ".count($validated).' expected. Aborting.'
            );
        }
    }

    /**
     * Classifies a table's email column against its expected pre/post state.
     *
     * email_hash's existence can't be used as part of this signal: up()
     * adds it unconditionally, on every driver, before this is ever called,
     * so by the time classifyTableState() runs it always exists regardless
     * of whether the rest of the conversion (widening email, backfilling
     * content) has happened. email's own column type is the only reliable
     * signal — only reports 'pre_migration' or 'already_converted'; any
     * other type throws immediately rather than guessing.
     *
     * @return 'pre_migration'|'already_converted'
     */
    private function classifyTableState(string $table, string $preType): string
    {
        $emailType = collect(DB::select(
            'SELECT data_type FROM information_schema.columns WHERE table_name = ? AND column_name = ?',
            [$table, 'email']
        ))->first()?->data_type;

        if ($emailType === null) {
            throw new \RuntimeException("{$table}.email: column not found. Refusing to proceed automatically.");
        }

        if ($emailType === 'text') {
            return 'already_converted';
        }

        if ($emailType === $preType) {
            return 'pre_migration';
        }

        throw new \RuntimeException(
            "{$table}.email: unrecognized type '{$emailType}', matching neither the pre- nor post-migration shape. "
            .'Refusing to proceed automatically — inspect this table manually.'
        );
    }

    /**
     * Confirms every non-null email genuinely decrypts, and that its hash
     * matches a fresh recompute, before letting the migration skip as a
     * no-op. Schema alone (email_hash exists, email is text) is consistent
     * with "already converted" and equally consistent with "someone added
     * the column and widened email without actually encrypting it" — this
     * is the check that tells the two apart. Never logs or throws with
     * email content — only table names and row ids.
     */
    private function assertAlreadyConverted(string $table): void
    {
        foreach (DB::table($table)->select([$this->primaryKeyColumn($table).' as id', 'email', 'email_hash'])->get() as $row) {
            if ($row->email === null) {
                if ($row->email_hash !== null) {
                    throw new \RuntimeException(
                        "{$table}.id={$row->id}: email is null but email_hash is not. Refusing to skip or convert automatically. Inspect this row manually."
                    );
                }

                continue;
            }

            try {
                $decrypted = Crypt::decryptString($row->email);
            } catch (DecryptException) {
                throw new \RuntimeException(
                    "{$table}.id={$row->id}: email has the post-migration column type but its content does not decrypt. "
                    .'This column type matches a completed migration, but the content does not — refusing to skip or convert automatically. Inspect this row manually.'
                );
            }

            if ($this->hash($decrypted) !== $row->email_hash) {
                throw new \RuntimeException(
                    "{$table}.id={$row->id}: email decrypts, but email_hash does not match a fresh recompute. "
                    .'Refusing to skip or convert automatically. Inspect this row manually.'
                );
            }
        }
    }

    private function hash(?string $email): ?string
    {
        $trimmed = trim((string) $email);

        if ($trimmed === '') {
            return null;
        }

        return hash_hmac('sha256', $trimmed, (string) config('app.key'));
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
     * Deliberately not reversible — same rationale as
     * 2026_10_14_000000_encrypt_student_appointments_clinical_fields.php. A
     * no-op down() would let `php artisan migrate:rollback` remove this
     * migration's row from the migrations table while leaving email
     * encrypted, email_hash populated, and the unique constraint moved — a
     * silently misleading "rollback succeeded" with nothing actually
     * reverted.
     *
     * Recovery after this has shipped is restoring users/students/employees
     * from the verified pre-deployment backup, not `artisan
     * migrate:rollback`, because any row written after the cutover exists
     * only in encrypted form with no "original plaintext" to revert to.
     */
    public function down(): void
    {
        throw new \RuntimeException(
            'This migration is not reversible. Restore users/students/employees from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
