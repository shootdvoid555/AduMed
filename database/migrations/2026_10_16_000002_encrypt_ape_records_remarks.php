<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Encrypts ape_records.remarks at rest.
     *
     * Same shape as 2026_10_16_000000_encrypt_patient_medical_infos_symptoms.php:
     * `remarks` is plain `text` before and after, so idempotency is
     * content-based rather than type-based — see that migration's docblock
     * for the full rationale.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rows = DB::table('ape_records')->select('id', 'remarks')->orderBy('id')->get();

        $state = $this->classifyContentState($rows);

        if ($state === 'already_converted') {
            return;
        }

        $validated = [];

        foreach ($rows as $row) {
            $validated[$row->id] = $row->remarks;
        }

        foreach ($validated as $id => $value) {
            DB::table('ape_records')->where('id', $id)->update([
                'remarks' => $value === null ? null : Crypt::encrypt($value, false),
            ]);
        }

        $verifiedRows = 0;

        foreach (DB::table('ape_records')->select('id', 'remarks')->get() as $row) {
            if ($row->remarks !== null) {
                try {
                    Crypt::decrypt($row->remarks, false);
                } catch (DecryptException) {
                    throw new RuntimeException(
                        "ape_records.id={$row->id}: verification failed to decrypt remarks. Aborting — nothing will be committed."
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
     * @return 'pre_migration'|'already_converted'
     */
    private function classifyContentState($rows): string
    {
        $decryptable = 0;
        $failed = 0;

        foreach ($rows as $row) {
            if ($row->remarks === null) {
                continue;
            }

            try {
                Crypt::decrypt($row->remarks, false);
                $decryptable++;
            } catch (DecryptException) {
                $failed++;
            }
        }

        if ($decryptable > 0 && $failed > 0) {
            throw new RuntimeException(
                'ape_records.remarks: mixed encrypted/plaintext content detected across rows — ambiguous state. '
                .'Refusing to proceed automatically — inspect this table manually.'
            );
        }

        return $failed === 0 && $decryptable > 0 ? 'already_converted' : 'pre_migration';
    }

    /**
     * Deliberately not reversible — same rationale as every other
     * encryption migration in this codebase. Recovery after this has
     * shipped is restoring ape_records from the verified pre-deployment
     * backup, not `artisan migrate:rollback`.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'This migration is not reversible. Restore ape_records from the verified pre-deployment backup instead of rolling back.'
        );
    }
};
