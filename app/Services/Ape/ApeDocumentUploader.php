<?php

namespace App\Services\Ape;

use App\Models\ApeDocument;
use App\Models\ApeRequiredTest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Shared by the clinic-staff and patient upload endpoints so the disk-write
 * and "replace resets review" rules live in exactly one place. Only one
 * document is kept per required test — a re-upload replaces the prior file
 * on disk and clears any existing review, since a physician must look at the
 * new file before clearance can proceed again. A replacement is written to a
 * new path first, the row is updated second, and the old file is deleted last,
 * so a failure at any step leaves the previous document intact. Contents are encrypted before
 * they reach the disk (see ApeDocumentStorage).
 */
class ApeDocumentUploader
{
    public function __construct(private readonly ApeDocumentStorage $storage) {}

    public function upload(
        ApeRequiredTest $requiredTest,
        UploadedFile $file,
        string $uploaderType,
        int|string $uploaderId,
    ): ApeDocument {
        $disk = Storage::disk($this->storage->disk());
        $previous = $requiredTest->document;
        $path = "ape/{$requiredTest->ape_record_id}/".$file->hashName();

        // 1-2. Encrypt and write to a new, distinct path. Nothing existing is touched
        // yet, so a failure here leaves the previous document and row exactly as they were.
        try {
            $this->storage->put($path, $file->get());
        } catch (Throwable $e) {
            $disk->delete($path); // a non-atomic write may have left a partial file
            throw $e;
        }

        // 3. Point the row at the new file only now that it is safely stored.
        try {
            $document = ApeDocument::updateOrCreate(
                ['ape_required_test_id' => $requiredTest->id],
                [
                    'file_path' => $path,
                    'original_filename' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by_type' => $uploaderType,
                    'uploaded_by_id' => $uploaderId,
                    'uploaded_at' => now(),
                    'reviewed_at' => null,
                    'reviewed_by' => null,
                ],
            );
        } catch (Throwable $e) {
            // The row still references the previous file; don't leave the new one orphaned.
            $disk->delete($path);
            throw $e;
        }

        // 4. Only now drop the previous file. If that fails the new document is already
        // live, so the worst case is an orphaned old file, which is logged by id.
        // After commit when the caller holds a transaction (patient replacement),
        // so a rollback can never leave the row pointing at a deleted file;
        // with no transaction open this runs immediately, exactly as before.
        if ($previous !== null && $previous->file_path !== $path) {
            DB::afterCommit(function () use ($disk, $previous, $document) {
                if (! $disk->delete($previous->file_path)) {
                    Log::warning('APE: replaced document file could not be deleted from storage.', ['ape_document_id' => $document->id]);
                }
            });
        }

        return $document;
    }
}
