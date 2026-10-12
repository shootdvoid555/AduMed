<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Encrypts dental_records.chart at rest.
     *
     * dental_records.chart is Postgres-native `json` (see
     * 2026_09_07_080914_create_dental_records_table.php), so Postgres itself
     * has rejected any non-JSON write to this column since it was created —
     * every existing row is already guaranteed syntactically valid JSON.
     * There is exactly one possible legacy state (plaintext JSON matching
     * OdontogramController's `required|array` contract), not a spectrum to
     * heuristically classify.
     *
     * Every row is decoded and validated (preflight) before any schema or
     * data write happens. The validated array from that preflight pass is
     * what gets encrypted — the original raw value is never re-decoded
     * during conversion, so there is no window where a row could be
     * re-interpreted differently between the two passes. If any row fails
     * preflight, the exception aborts before `ALTER COLUMN` ever runs.
     *
     * The whole method runs inside one Postgres transaction (Laravel wraps
     * migrations in a transaction by default when the grammar supports it —
     * true for Postgres, see Migration::$withinTransaction and
     * PostgresGrammar::$transactions). Any exception anywhere below rolls
     * back the column-type change and every row update together, and
     * Laravel never records this migration as having run (the migrations
     * table is only written after `up()` returns without throwing).
     *
     * Nothing here logs or throws with chart content — only row ids.
     */
    public function up(): void
    {
        // This conversion is Postgres-specific (raw ALTER COLUMN TYPE syntax,
        // and the whole rationale is Postgres's json column type rejecting
        // ciphertext). SQLite — used by the test suite's RefreshDatabase —
        // has no such type enforcement in the first place: it stores this
        // column as untyped text regardless of the declared "json" type, so
        // it already tolerates encrypted ciphertext with no conversion
        // needed. Skipping here, rather than running Postgres DDL that
        // SQLite's grammar can't parse, matches the existing precedent in
        // 2026_10_03_000000_allow_multiple_dental_records_per_patient.php.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rows = DB::table('dental_records')->select('id', 'chart')->orderBy('id')->get();

        // Preflight: validate every row before writing anything. Collect the
        // validated array per row so conversion encrypts exactly what was
        // validated, not a fresh decode of the original value.
        $validated = [];

        foreach ($rows as $row) {
            $decoded = json_decode($row->chart, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException(
                    "dental_records.id={$row->id}: stored value is not valid JSON despite the column's json type. Aborting before any change."
                );
            }

            if (! is_array($decoded)) {
                throw new \RuntimeException(
                    "dental_records.id={$row->id}: decoded value is not an array (contract is required|array). Aborting before any change."
                );
            }

            $validated[$row->id] = $decoded;
        }

        // Schema change — only reached once every row above passed preflight.
        DB::statement('ALTER TABLE dental_records ALTER COLUMN chart TYPE text');

        // Convert using the preflight-validated array, not a re-decode.
        foreach ($validated as $id => $decoded) {
            DB::table('dental_records')->where('id', $id)->update([
                'chart' => Crypt::encrypt(json_encode($decoded), false),
            ]);
        }

        // Verify every row decrypts and still matches the expected contract
        // before this method can return successfully.
        $verifiedCount = 0;

        foreach (DB::table('dental_records')->select('id', 'chart')->get() as $row) {
            try {
                $decrypted = Crypt::decrypt($row->chart, false);
            } catch (DecryptException) {
                throw new \RuntimeException(
                    "dental_records.id={$row->id}: verification failed to decrypt. Aborting — nothing will be committed."
                );
            }

            if (! is_array(json_decode($decrypted, true))) {
                throw new \RuntimeException(
                    "dental_records.id={$row->id}: verification decrypted but did not decode to an array. Aborting."
                );
            }

            $verifiedCount++;
        }

        if ($verifiedCount !== count($validated)) {
            throw new \RuntimeException(
                "Verification count mismatch: {$verifiedCount} verified vs ".count($validated).' expected. Aborting.'
            );
        }
    }

    /**
     * Deliberately not reversible. A no-op down() would let
     * `php artisan migrate:rollback` remove this migration's row from the
     * migrations table while leaving the column as `text` and every value
     * encrypted — a silently misleading "rollback succeeded" with nothing
     * actually reverted. Throwing is the smaller, safe choice over building
     * and testing a genuine decrypt-back-to-plaintext path that nothing
     * currently needs.
     *
     * Recovery after this has shipped is restoring dental_records from the
     * verified pre-deployment backup (see deployment report) — not
     * `artisan migrate:rollback` — because any row written after the
     * cutover exists only in encrypted form with no "original plaintext" to
     * revert to.
     */
    public function down(): void
    {
        throw new \RuntimeException(
            'This migration is not reversible. Restore dental_records from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
