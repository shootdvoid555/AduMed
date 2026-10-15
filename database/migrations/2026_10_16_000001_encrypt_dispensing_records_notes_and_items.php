<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Encrypts dispensing_records.notes and .dispensed_items at rest.
     *
     * dispensed_items is Postgres-native `json` (see
     * 2026_05_06_000001_create_dispensing_records_table.php), so its column
     * type is a reliable pre/post signal exactly like dental_records.chart
     * was. notes is plain `text` before and after — same as
     * patient_medical_infos.symptoms, its idempotency is content-based
     * (every non-null value is checked against Crypt::decrypt(); all-decrypt
     * means already converted, all-fail means pre-migration, a mix is
     * ambiguous and throws).
     *
     * Both columns are classified and preflighted together so a single row
     * can't end up with one column converted and the other not — the whole
     * row set is validated before any write, matching the two-column
     * grouping precedent in
     * 2026_10_14_000000_encrypt_student_appointments_clinical_fields.php.
     *
     * notes' content-based classifier has a state dispensed_items' type
     * signal never does: 'no_evidence', when every notes value is null.
     * A column with nothing to test is equally consistent with "already
     * converted" and "not yet converted" — reconcileStates() defers to
     * dispensed_items' real signal in that case rather than forcing a
     * mismatch, so an all-null notes column never blocks a legitimate
     * already-converted (or legitimate pre-migration) dispensed_items
     * state. Any disagreement between two REAL signals is still a genuine
     * partial-conversion state and still throws.
     *
     * Runs inside one Postgres transaction; any exception rolls back every
     * change together and this migration is never recorded as having run.
     * Nothing here logs or throws with dispensed-item or note content —
     * only row ids.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rows = DB::table('dispensing_records')->select('id', 'notes', 'dispensed_items')->orderBy('id')->get();

        $itemsType = collect(DB::select(
            "SELECT data_type FROM information_schema.columns WHERE table_name = 'dispensing_records' AND column_name = 'dispensed_items'"
        ))->first()?->data_type;

        $itemsState = match ($itemsType) {
            'json' => 'pre_migration',
            'text' => 'already_converted',
            default => throw new RuntimeException(
                "dispensing_records.dispensed_items: unrecognized type '{$itemsType}', matching neither the pre- nor post-migration shape. "
                .'Refusing to proceed automatically — inspect this table manually.'
            ),
        };

        $notesState = $this->classifyNotesContentState($rows);

        $state = $this->reconcileStates($itemsState, $notesState);

        if ($state === 'already_converted') {
            $this->assertAlreadyConverted($rows);

            return;
        }

        $this->convert($rows);
    }

    /**
     * Combines dispensed_items' type-based signal (always a real pre/post
     * signal — the column's type always resolves to one or the other,
     * regardless of row count) with notes' content-based signal (which may
     * carry no evidence either way, when every notes value is null) into
     * one decision for the row set as a whole.
     *
     * notes reporting 'no_evidence' defers entirely to dispensed_items'
     * real signal — a column with nothing to test is equally consistent
     * with either state and must not force a mismatch. Any disagreement
     * between two real signals is a genuine partial-conversion state and
     * still throws, matching the original two-column-must-agree intent.
     *
     * @return 'pre_migration'|'already_converted'
     */
    private function reconcileStates(string $itemsState, string $notesState): string
    {
        if ($notesState === 'no_evidence') {
            return $itemsState;
        }

        if ($itemsState === $notesState) {
            return $itemsState;
        }

        throw new RuntimeException(
            "dispensing_records: partial conversion detected — dispensed_items is {$itemsState} but notes is {$notesState}. "
            .'Refusing to proceed automatically — this needs manual inspection before the migration can run safely.'
        );
    }

    private function convert($rows): void
    {
        // Preflight: validate every row before writing anything.
        $validated = [];

        foreach ($rows as $row) {
            $decodedItems = json_decode($row->dispensed_items, true);

            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decodedItems)) {
                throw new RuntimeException(
                    "dispensing_records.id={$row->id}: dispensed_items is not a valid JSON array despite the column's json type. Aborting before any change."
                );
            }

            $validated[$row->id] = [
                'notes' => $row->notes,
                'dispensed_items' => $decodedItems,
            ];
        }

        // Schema change — only reached once every row above passed preflight.
        DB::statement('ALTER TABLE dispensing_records ALTER COLUMN dispensed_items TYPE text');

        foreach ($validated as $id => $values) {
            DB::table('dispensing_records')->where('id', $id)->update([
                'notes' => $values['notes'] === null ? null : Crypt::encrypt($values['notes'], false),
                'dispensed_items' => Crypt::encrypt(json_encode($values['dispensed_items']), false),
            ]);
        }

        // Verify every row decrypts (and dispensed_items still decodes to an
        // array) before this method can return successfully.
        $verifiedRows = 0;

        foreach (DB::table('dispensing_records')->select('id', 'notes', 'dispensed_items')->get() as $row) {
            if ($row->notes !== null) {
                try {
                    Crypt::decrypt($row->notes, false);
                } catch (DecryptException) {
                    throw new RuntimeException(
                        "dispensing_records.id={$row->id}: verification failed to decrypt notes. Aborting — nothing will be committed."
                    );
                }
            }

            try {
                $decryptedItems = Crypt::decrypt($row->dispensed_items, false);
            } catch (DecryptException) {
                throw new RuntimeException(
                    "dispensing_records.id={$row->id}: verification failed to decrypt dispensed_items. Aborting — nothing will be committed."
                );
            }

            if (! is_array(json_decode($decryptedItems, true))) {
                throw new RuntimeException(
                    "dispensing_records.id={$row->id}: dispensed_items verification decrypted but did not decode to an array. Aborting."
                );
            }

            $verifiedRows++;
        }

        if ($verifiedRows !== count($validated)) {
            throw new RuntimeException(
                "Verification row-count mismatch: {$verifiedRows} verified vs ".count($validated).' expected. Aborting.'
            );
        }
    }

    /**
     * @return 'pre_migration'|'already_converted'|'no_evidence'
     */
    private function classifyNotesContentState($rows): string
    {
        $decryptable = 0;
        $failed = 0;

        foreach ($rows as $row) {
            if ($row->notes === null) {
                continue;
            }

            try {
                Crypt::decrypt($row->notes, false);
                $decryptable++;
            } catch (DecryptException) {
                $failed++;
            }
        }

        if ($decryptable > 0 && $failed > 0) {
            throw new RuntimeException(
                'dispensing_records.notes: mixed encrypted/plaintext content detected across rows — ambiguous state. '
                .'Refusing to proceed automatically — inspect this table manually.'
            );
        }

        if ($decryptable === 0 && $failed === 0) {
            // No non-null notes anywhere in the table — content gives no
            // evidence either way. Resolved by reconcileStates() against
            // dispensed_items' real signal, never assumed pre-migration.
            return 'no_evidence';
        }

        return $failed === 0 ? 'already_converted' : 'pre_migration';
    }

    /**
     * Confirms every non-null dispensed_items value genuinely decrypts to a
     * JSON array before letting the migration skip as a no-op. Column type
     * alone (text) is consistent with "already converted" and equally
     * consistent with "someone widened the column without encrypting it" —
     * this is the check that tells the two apart.
     */
    private function assertAlreadyConverted($rows): void
    {
        foreach ($rows as $row) {
            if ($row->dispensed_items === null) {
                continue;
            }

            try {
                $decrypted = Crypt::decrypt($row->dispensed_items, false);
            } catch (DecryptException) {
                throw new RuntimeException(
                    "dispensing_records.id={$row->id}: dispensed_items has the post-migration column type but its content does not decrypt. "
                    .'Refusing to skip or convert automatically. Inspect this row manually.'
                );
            }

            if (! is_array(json_decode($decrypted, true))) {
                throw new RuntimeException(
                    "dispensing_records.id={$row->id}: dispensed_items decrypts but does not decode to an array. "
                    .'Refusing to skip or convert automatically. Inspect this row manually.'
                );
            }
        }
    }

    /**
     * Deliberately not reversible — same rationale as every other
     * encryption migration in this codebase. Recovery after this has
     * shipped is restoring dispensing_records from the verified
     * pre-deployment backup, not `artisan migrate:rollback`.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'This migration is not reversible. Restore dispensing_records from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
