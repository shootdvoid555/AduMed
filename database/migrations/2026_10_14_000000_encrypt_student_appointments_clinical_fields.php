<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Columns covered by this migration, grouped by storage shape. The JSON
     * group round-trips through json_encode/json_decode on either side of
     * encryption; the text group is encrypted as-is.
     *
     * @var list<string>
     */
    private const JSON_COLUMNS = ['consultation_vitals', 'consultation_symptoms', 'follow_up_plan'];

    /**
     * @var list<string>
     */
    private const TEXT_COLUMNS = ['reason', 'chief_complaint', 'additional_notes', 'rejection_note'];

    /**
     * Columns whose Postgres column type actually changes across this
     * migration, mapped to their expected type before/after. additional_notes
     * and rejection_note are deliberately absent: both were already `text`
     * before this migration and remain `text` after it, so their column type
     * carries no signal about whether this migration has run — only these
     * five do.
     *
     * @var array<string, array{pre: string, post: string}>
     */
    private const SHAPE_COLUMNS = [
        'reason' => ['pre' => 'character varying', 'post' => 'text'],
        'chief_complaint' => ['pre' => 'character varying', 'post' => 'text'],
        'consultation_vitals' => ['pre' => 'json', 'post' => 'text'],
        'consultation_symptoms' => ['pre' => 'json', 'post' => 'text'],
        'follow_up_plan' => ['pre' => 'json', 'post' => 'text'],
    ];

    /**
     * Encrypts the free-text and JSON clinical fields on student_appointments
     * at rest: chief complaint, additional notes, rejection note, vitals,
     * symptoms, and the follow-up plan.
     *
     * Unlike dental_records.chart, these columns were never guaranteed to
     * contain well-formed JSON by a database-level type: reason/chief_complaint
     * are varchar(500) and additional_notes/rejection_note are plain text
     * (see 2026_04_26_000004_create_student_appointments_table.php,
     * 2026_05_04_000000_add_consultation_fields_to_student_appointments_table.php,
     * 2026_05_02_000012_add_rejection_note_to_student_appointments_table.php).
     * Only consultation_vitals/consultation_symptoms/follow_up_plan are
     * Postgres-native `json`, so only those three are guaranteed valid JSON
     * by the column type the same way chart was. The text columns are
     * encrypted as opaque strings — no JSON decode is attempted on them.
     *
     * Every row is validated (preflight) before any schema or data write
     * happens. Values captured during preflight are what gets encrypted —
     * nothing is re-read from the original columns during conversion, so
     * there is no window where a row could be reinterpreted differently
     * between the two passes. If any row fails preflight, the exception
     * aborts before any ALTER COLUMN runs.
     *
     * reason/chief_complaint are widened from varchar(500) to text because
     * Laravel's encrypted-cast ciphertext (base64 JSON envelope with IV and
     * MAC) is reliably larger than the plaintext and can exceed 500 chars
     * even for short original values.
     *
     * The whole method runs inside one Postgres transaction (Laravel wraps
     * migrations in a transaction by default when the grammar supports it —
     * true for Postgres). Any exception below rolls back every column-type
     * change and row update together, and this migration is never recorded
     * as having run.
     *
     * Nothing here logs or throws with column content — only row ids and
     * column names.
     */
    public function up(): void
    {
        // Postgres-specific, same rationale as
        // 2026_10_12_120042_encrypt_dental_records_chart.php: the raw ALTER
        // COLUMN TYPE statements below are Postgres syntax, and SQLite (used
        // by the test suite's RefreshDatabase) stores every one of these
        // columns as untyped text regardless of declared type, so it already
        // tolerates encrypted ciphertext with no conversion needed.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $columns = [...self::TEXT_COLUMNS, ...self::JSON_COLUMNS];

        // Idempotency guard. Column type alone proves which schema state
        // we're in, but it does NOT prove the content matches that state —
        // a column being `text` is consistent with "already encrypted" and
        // equally consistent with "someone widened the column without
        // encrypting it." See classifySchemaState()/assertAlreadyConverted()
        // for how each case below is actually decided.
        $shapeState = $this->classifySchemaState();

        if ($shapeState === 'already_converted') {
            // Schema says this has run. Verify the content agrees before
            // trusting that and skipping — if it doesn't, this is an
            // ambiguous state (text-typed columns holding something other
            // than our ciphertext) and the right move is to fail loudly, not
            // guess. Guessing "skip" risks leaving real plaintext
            // unencrypted forever; guessing "convert" risks double-encrypting
            // genuine ciphertext mixed in with it. See
            // assertAlreadyConverted() for the row-by-row check.
            $this->assertAlreadyConverted($columns);

            return;
        }

        // $shapeState === 'pre_migration' falls through to the normal
        // convert path below.
        $rows = DB::table('student_appointments')
            ->select(['id', ...$columns])
            ->orderBy('id')
            ->get();

        // Preflight: validate every row before writing anything.
        $validated = [];

        foreach ($rows as $row) {
            $values = [];

            foreach (self::TEXT_COLUMNS as $column) {
                // Any string or null is a valid value for a text column —
                // nothing to validate beyond what the column type already
                // guarantees.
                $values[$column] = $row->{$column};
            }

            foreach (self::JSON_COLUMNS as $column) {
                $raw = $row->{$column};

                if ($raw === null) {
                    $values[$column] = null;

                    continue;
                }

                $decoded = json_decode($raw, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: {$column} is not valid JSON despite the column's json type. Aborting before any change."
                    );
                }

                if (! is_array($decoded)) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: {$column} decoded value is not an array. Aborting before any change."
                    );
                }

                $values[$column] = $decoded;
            }

            $validated[$row->id] = $values;
        }

        // Schema changes — only reached once every row above passed preflight.
        DB::statement('ALTER TABLE student_appointments ALTER COLUMN reason TYPE text');
        DB::statement('ALTER TABLE student_appointments ALTER COLUMN chief_complaint TYPE text');

        foreach (self::JSON_COLUMNS as $column) {
            DB::statement("ALTER TABLE student_appointments ALTER COLUMN {$column} TYPE text");
        }

        // Convert using the preflight-validated values, not a re-read.
        foreach ($validated as $id => $values) {
            $update = [];

            foreach (self::TEXT_COLUMNS as $column) {
                $update[$column] = $values[$column] === null
                    ? null
                    : Crypt::encrypt($values[$column], false);
            }

            foreach (self::JSON_COLUMNS as $column) {
                $update[$column] = $values[$column] === null
                    ? null
                    : Crypt::encrypt(json_encode($values[$column]), false);
            }

            DB::table('student_appointments')->where('id', $id)->update($update);
        }

        // Verify every row decrypts (and, for the JSON columns, still
        // decodes to an array) before this method can return successfully.
        $verifiedRows = 0;

        foreach (DB::table('student_appointments')->select(['id', ...$columns])->get() as $row) {
            foreach (self::TEXT_COLUMNS as $column) {
                $value = $row->{$column};

                if ($value === null) {
                    continue;
                }

                try {
                    Crypt::decrypt($value, false);
                } catch (DecryptException) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: verification failed to decrypt {$column}. Aborting — nothing will be committed."
                    );
                }
            }

            foreach (self::JSON_COLUMNS as $column) {
                $value = $row->{$column};

                if ($value === null) {
                    continue;
                }

                try {
                    $decrypted = Crypt::decrypt($value, false);
                } catch (DecryptException) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: verification failed to decrypt {$column}. Aborting — nothing will be committed."
                    );
                }

                if (! is_array(json_decode($decrypted, true))) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: {$column} verification decrypted but did not decode to an array. Aborting."
                    );
                }
            }

            $verifiedRows++;
        }

        if ($verifiedRows !== count($validated)) {
            throw new \RuntimeException(
                "Verification row-count mismatch: {$verifiedRows} verified vs ".count($validated).' expected. Aborting.'
            );
        }
    }

    /**
     * Classifies the five type-changing columns (SHAPE_COLUMNS) against
     * their expected pre/post types, and decides whether the table is in a
     * clean pre-migration state, a clean already-converted state, or
     * something else that needs a human before this can proceed.
     *
     * Only reports 'pre_migration' or 'already_converted' — anything else
     * (a mix of pre- and post-type columns, or a column whose type matches
     * neither) throws immediately, naming exactly which columns disagree.
     * This migration never guesses its way through a state it doesn't
     * recognize.
     *
     * @return 'pre_migration'|'already_converted'
     */
    private function classifySchemaState(): string
    {
        $types = collect(DB::select(
            "SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'student_appointments' AND column_name = ANY(?)",
            ['{'.implode(',', array_keys(self::SHAPE_COLUMNS)).'}']
        ))->pluck('data_type', 'column_name');

        $pre = [];
        $post = [];
        $unexpected = [];

        foreach (self::SHAPE_COLUMNS as $column => $expected) {
            $actual = $types[$column] ?? null;

            match ($actual) {
                $expected['pre'] => $pre[] = $column,
                $expected['post'] => $post[] = $column,
                default => $unexpected[] = "{$column} (type: ".($actual ?? 'missing').')',
            };
        }

        if ($unexpected !== []) {
            throw new \RuntimeException(
                'student_appointments: column(s) with an unrecognized type, matching neither the pre- nor post-migration shape: '
                .implode(', ', $unexpected).'. Refusing to proceed automatically — inspect this table manually.'
            );
        }

        if ($pre !== [] && $post !== []) {
            throw new \RuntimeException(
                'student_appointments: partial conversion detected — '
                .implode(', ', $post).' already match the post-migration type, but '
                .implode(', ', $pre).' still match the pre-migration type. '
                .'Refusing to proceed automatically — this needs manual inspection before the migration can run safely.'
            );
        }

        return $post !== [] ? 'already_converted' : 'pre_migration';
    }

    /**
     * Confirms every non-null value in every one of the seven columns is
     * genuinely our ciphertext before letting the migration skip as a no-op.
     *
     * classifySchemaState() only establishes that the schema SHAPE looks
     * post-migration; it says nothing about additional_notes/rejection_note
     * (always `text`, no type signal either way) and nothing about whether
     * the "text" columns actually hold ciphertext rather than plaintext that
     * happened to be sitting in a widened column. This is the check that
     * actually proves it, row by row.
     *
     * A table with no non-null values in any of these columns can't be
     * proven either way from content — but there's also nothing at risk
     * either way, so that case is treated as safe to skip.
     *
     * Never logs or throws with column content — only row ids and column
     * names.
     */
    private function assertAlreadyConverted(array $columns): void
    {
        foreach (DB::table('student_appointments')->select(['id', ...$columns])->orderBy('id')->get() as $row) {
            foreach ($columns as $column) {
                $value = $row->{$column};

                if ($value === null) {
                    continue;
                }

                try {
                    $decrypted = Crypt::decrypt($value, false);
                } catch (DecryptException) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: {$column} has the post-migration column type but its content does not decrypt. "
                        .'This column type matches a completed migration, but the content does not — refusing to skip or convert automatically. Inspect this row manually.'
                    );
                }

                if (in_array($column, self::JSON_COLUMNS, true) && ! is_array(json_decode($decrypted, true))) {
                    throw new \RuntimeException(
                        "student_appointments.id={$row->id}: {$column} decrypts but does not decode to an array. "
                        .'Refusing to skip or convert automatically. Inspect this row manually.'
                    );
                }
            }
        }
    }

    /**
     * Deliberately not reversible — same rationale as
     * 2026_10_12_120042_encrypt_dental_records_chart.php. A no-op down()
     * would let `php artisan migrate:rollback` remove this migration's row
     * from the migrations table while leaving every column encrypted and
     * widened to text — a silently misleading "rollback succeeded" with
     * nothing actually reverted.
     *
     * Recovery after this has shipped is restoring student_appointments from
     * the verified pre-deployment backup, not `artisan migrate:rollback`,
     * because any row written after the cutover exists only in encrypted
     * form with no "original plaintext" to revert to.
     */
    public function down(): void
    {
        throw new \RuntimeException(
            'This migration is not reversible. Restore student_appointments from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
