<?php

namespace App\Console\Commands;

use App\Models\ApeDocument;
use App\Services\Ape\ApeDocumentStorage;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Throwable;

/**
 * Explicit migration of APE document files uploaded before application-level
 * encryption existed. Dry run unless --apply is passed. Run it once per
 * environment, with that environment's APE_DOCUMENTS_DISK and APP_KEY, after
 * every app instance is running the encrypting code, and ideally in
 * maintenance mode (a replacement or deletion racing the command is detected
 * and skipped, but only maintenance mode closes that window completely).
 *
 * Storage may not offer atomic rename (S3) or atomic writes (local), so each
 * file goes through a verified temporary copy:
 *   1. write the encrypted copy to "<path>.enc-tmp" and read it back, decrypt
 *      it and compare its hash with the plaintext;
 *   2. only then overwrite "<path>" with those verified bytes, and verify again;
 *   3. delete the temporary copy.
 * The plaintext original is untouched until step 2, and from step 1 on a
 * verified ciphertext copy exists, so a crash at any point leaves either the
 * plaintext or a verified ciphertext. Re-running resumes: a leftover
 * temporary copy is verified and used to repair an original that was
 * truncated mid-overwrite. Files already marked encrypted are only verified,
 * never rewritten (this command does not re-key; see ApeDocumentStorage).
 *
 * Complete means a dry run exits 0 and prints the completion message, which
 * requires 0 plaintext, 0 failed, 0 storage errors and 0 missing files among the
 * ape_documents rows. Files on the disk that no row references are never scanned.
 * Output only ever names document ids, never filenames, contents or ciphertext.
 */
class EncryptApeDocumentsCommand extends Command
{
    private const TMP_SUFFIX = '.enc-tmp';

    protected $signature = 'ape:encrypt-documents
        {--apply : Actually encrypt plaintext files (default is a dry run that only reports)}';

    protected $description = 'Encrypt existing plaintext APE document files in place, verifying each one.';

    public function handle(ApeDocumentStorage $storage): int
    {
        $apply = (bool) $this->option('apply');
        $disk = Storage::disk($storage->disk());
        $total = 0;
        $counts = ['encrypted' => 0, 'plaintext' => 0, 'migrated' => 0, 'repaired' => 0, 'missing' => 0, 'failed' => 0, 'errors' => 0];

        $this->info(($apply ? 'Encrypting' : 'Dry run for').' APE documents on disk ['.$storage->disk().'].');

        foreach (ApeDocument::query()->orderBy('id')->cursor() as $document) {
            $total++;
            $path = $document->file_path;
            $tmp = $path.self::TMP_SUFFIX;

            // read() is null only for a confirmed-absent file; a provider error throws,
            // and then nothing is known about this document, so it is neither migrated
            // nor reported as missing.
            try {
                $stored = $storage->read($path);
                $tmpStored = $storage->read($tmp);
            } catch (FilesystemException) {
                $counts['errors']++;
                $this->error("#{$document->id}: storage read failed (not a missing file); status unknown.");

                continue;
            }

            // A previous run was interrupted after verifying a ciphertext copy.
            if ($tmpStored !== null && $this->decryptsCleanly($storage, $tmpStored)) {
                $originalIsGood = $stored !== null && ! $this->needsRepair($storage, $stored, $tmpStored);

                if (! $originalIsGood && $apply) {
                    if ($this->writeVerified($storage, $path, $tmpStored, $storage->decrypt($tmpStored))) {
                        $disk->delete($tmp);
                        $counts['repaired']++;
                    } else {
                        $counts['failed']++;
                        $this->error("#{$document->id}: could not repair from the verified temporary copy; it was kept.");
                    }

                    continue;
                }

                if ($originalIsGood && $apply && ApeDocumentStorage::isEncrypted($stored)) {
                    $disk->delete($tmp);
                }
            }

            if ($stored === null) {
                $counts['missing']++;
                $this->warn("#{$document->id}: file does not exist on the disk.");

                continue;
            }

            if (ApeDocumentStorage::isEncrypted($stored)) {
                if ($this->decryptsCleanly($storage, $stored)) {
                    $counts['encrypted']++;
                } else {
                    $counts['failed']++;
                    $this->error("#{$document->id}: marked encrypted but does not decrypt (wrong APP_KEY or corrupt).");
                }

                continue;
            }

            $counts['plaintext']++;

            if (! $apply) {
                continue;
            }

            if ($this->migrate($storage, $document, $stored)) {
                $counts['migrated']++;
            } else {
                $counts['failed']++;
            }
        }

        $this->table(
            ['already encrypted', 'plaintext found', 'migrated now', 'repaired', 'missing', 'storage errors', 'failed'],
            [[$counts['encrypted'], $counts['plaintext'], $counts['migrated'], $counts['repaired'], $counts['missing'], $counts['errors'], $counts['failed']]],
        );

        $remaining = $apply ? $counts['plaintext'] - $counts['migrated'] : $counts['plaintext'];
        // A row with no file behind it is not "nothing to encrypt": the usual cause is
        // APE_DOCUMENTS_DISK pointing at the wrong (e.g. default local) disk, in which
        // case the real files were never inspected. Treat it as inconclusive.
        $inconclusive = $counts['failed'] + $counts['errors'] + $counts['missing'];

        if ($counts['missing'] > 0) {
            $this->warn("{$counts['missing']} database row(s) reference a file that does not exist on disk [{$storage->disk()}].");
            $this->warn('Verify APE_DOCUMENTS_DISK (and the AWS_* settings) point at the disk that holds the documents before trusting this run.');
            $this->warn('If the rows are genuinely broken, see ape:clean-broken-documents.');
        }

        if ($remaining === 0 && $inconclusive === 0) {
            $this->line("No plaintext remains among the {$total} database-referenced document file(s) inspected.");
            $this->line('Files on the disk that no ape_documents row references were not scanned.');
        } else {
            $this->line("Plaintext documents still remaining: {$remaining}; failed: {$counts['failed']}; storage errors: {$counts['errors']}; missing files: {$counts['missing']}. Do not treat the migration as complete.");
        }

        if (! $apply && $counts['plaintext'] > 0) {
            $this->line('Dry run only. Re-run with --apply to encrypt the plaintext files.');
        }

        return $inconclusive > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function migrate(ApeDocumentStorage $storage, ApeDocument $document, string $plaintext): bool
    {
        $disk = Storage::disk($storage->disk());
        $path = $document->file_path;
        $tmp = $path.self::TMP_SUFFIX;

        try {
            $encrypted = ApeDocumentStorage::MAGIC.Crypt::encryptString($plaintext);

            // 1. Verified ciphertext copy; the original is still untouched.
            if (! $this->writeVerified($storage, $tmp, $encrypted, $plaintext)) {
                $disk->delete($tmp);
                $this->error("#{$document->id}: temporary encrypted copy failed verification; original left as is.");

                return false;
            }

            // The document may have been replaced or deleted while we worked.
            $fresh = ApeDocument::query()->find($document->id);
            $current = $storage->read($path);
            if ($fresh === null || $fresh->file_path !== $path || $current === null || ! hash_equals(hash('sha256', $plaintext), hash('sha256', $current))) {
                $disk->delete($tmp);
                $this->warn("#{$document->id}: changed while migrating; skipped. Re-run the command.");

                return false;
            }

            // 2. Overwrite with the already verified bytes, then verify again.
            if (! $this->writeVerified($storage, $path, $encrypted, $plaintext)) {
                // The temporary copy stays: it is the verified ciphertext a re-run repairs from.
                $this->error("#{$document->id}: overwrite failed verification; kept the verified temporary copy for repair. Re-run the command.");

                return false;
            }

            // 3.
            $disk->delete($tmp);

            return true;
        } catch (Throwable) {
            $this->error("#{$document->id}: storage error while migrating; kept any temporary copy. Re-run the command.");

            return false;
        }
    }

    /** Writes $stored to $path, reads it back, and requires it to decrypt to $plaintext. */
    private function writeVerified(ApeDocumentStorage $storage, string $path, string $stored, string $plaintext): bool
    {
        try {
            $storage->putStored($path, $stored);
            $readBack = $storage->read($path);

            return $readBack !== null
                && ApeDocumentStorage::isEncrypted($readBack)
                && hash_equals(hash('sha256', $plaintext), hash('sha256', $storage->decrypt($readBack)));
        } catch (Throwable) {
            return false;
        }
    }

    private function decryptsCleanly(ApeDocumentStorage $storage, string $stored): bool
    {
        try {
            $storage->decrypt($stored);

            return ApeDocumentStorage::isEncrypted($stored);
        } catch (DecryptException) {
            return false;
        }
    }

    /**
     * True when the original looks damaged by an interrupted overwrite: marked
     * encrypted but undecryptable, or empty / a truncated start of the verified
     * ciphertext. Genuine plaintext is never "repaired" from the temporary copy.
     */
    private function needsRepair(ApeDocumentStorage $storage, string $original, string $tmpStored): bool
    {
        if (ApeDocumentStorage::isEncrypted($original)) {
            return ! $this->decryptsCleanly($storage, $original);
        }

        return $original === '' || str_starts_with($tmpStored, $original);
    }
}
