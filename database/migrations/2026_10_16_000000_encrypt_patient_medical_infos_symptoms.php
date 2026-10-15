<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Encrypts patient_medical_infos.symptoms at rest.
     *
     * Unlike the student_appointments/dental_records/email migrations,
     * `symptoms` is a plain `text` column before AND after this migration —
     * encrypting it changes no Postgres column type, so there is no
     * information_schema signal to classify "already run" vs. "not yet
     * run" the way those migrations do. Idempotency here is content-based
     * instead: every non-null value is attempted against Crypt::decrypt();
     * if all of them succeed, the table is treated as already converted;
     * if all of them fail, it's treated as pre-migration; anything mixed is
     * an ambiguous state and throws rather than guessing (same philosophy
     * as the type-based classifiers elsewhere, just applied to content
     * since type gives no signal on this column).
     *
     * Every row is read once up front (preflight) and that captured value
     * is what gets encrypted — nothing is re-read mid-conversion. The whole
     * method runs inside one Postgres transaction (Laravel wraps migrations
     * in a transaction when the grammar supports it, true for Postgres);
     * any exception rolls back every row update together and this
     * migration is never recorded as having run.
     *
     * Nothing here logs or throws with symptom content — only row ids.
     */
    public function up(): void
    {
        // Postgres-specific in spirit (this codebase's encryption migrations
        // are written this way because the sibling migrations have real
        // ALTER COLUMN TYPE statements to guard). This one has no DDL at
        // all, but SQLite (the test suite's RefreshDatabase connection)
        // already tolerates ciphertext in an untyped text column, so there's
        // nothing this needs to do differently there either — the guard is
        // kept for consistency with every other encryption migration in
        // this codebase and so a future SQLite-specific quirk can't sneak
        // ciphertext through an unverified path.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rows = DB::table('patient_medical_infos')->select('id', 'symptoms')->orderBy('id')->get();

        $state = $this->classifyContentState($rows);

        if ($state === 'already_converted') {
            return;
        }

        // Preflight: capture every value before any write. Any string or
        // null is valid for a text column — nothing else to validate.
        $validated = [];

        foreach ($rows as $row) {
            $validated[$row->id] = $row->symptoms;
        }

        foreach ($validated as $id => $value) {
            DB::table('patient_medical_infos')->where('id', $id)->update([
                'symptoms' => $value === null ? null : Crypt::encrypt($value, false),
            ]);
        }

        // Verify every row decrypts before this method can return successfully.
        $verifiedRows = 0;

        foreach (DB::table('patient_medical_infos')->select('id', 'symptoms')->get() as $row) {
            if ($row->symptoms !== null) {
                try {
                    Crypt::decrypt($row->symptoms, false);
                } catch (DecryptException) {
                    throw new RuntimeException(
                        "patient_medical_infos.id={$row->id}: verification failed to decrypt symptoms. Aborting — nothing will be committed."
                    );
                }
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
     * Classifies whether `symptoms` content is already encrypted, not yet
     * encrypted, or ambiguous (a mix of both — never guessed, always
     * thrown). A table with no non-null values can't be proven either way
     * from content, but there's also nothing at risk either way, so that
     * case is treated as pre-migration (the convert loop below is then a
     * safe no-op against zero rows).
     *
     * @return 'pre_migration'|'already_converted'
     */
    private function classifyContentState($rows): string
    {
        $decryptable = 0;
        $failed = 0;

        foreach ($rows as $row) {
            if ($row->symptoms === null) {
                continue;
            }

            try {
                Crypt::decrypt($row->symptoms, false);
                $decryptable++;
            } catch (DecryptException) {
                $failed++;
            }
        }

        if ($decryptable > 0 && $failed > 0) {
            throw new RuntimeException(
                'patient_medical_infos.symptoms: mixed encrypted/plaintext content detected across rows — ambiguous state. '
                .'Refusing to proceed automatically — inspect this table manually.'
            );
        }

        return $failed === 0 && $decryptable > 0 ? 'already_converted' : 'pre_migration';
    }

    /**
     * Deliberately not reversible — same rationale as every other
     * encryption migration in this codebase. Recovery after this has
     * shipped is restoring patient_medical_infos from the verified
     * pre-deployment backup, not `artisan migrate:rollback`.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'This migration is not reversible. Restore patient_medical_infos from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
