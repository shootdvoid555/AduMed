<?php

namespace App\Services\Ape;

use App\Models\ApeDocument;
use App\Models\ApeRequiredTest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Shared by the clinic-staff and patient upload endpoints so the disk-write
 * and "replace resets review" rules live in exactly one place. Only one
 * document is kept per required test — a re-upload replaces the prior file
 * on disk and clears any existing review, since a physician must look at the
 * new file before clearance can proceed again. Contents are encrypted before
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
        $disk = config('ape.documents_disk');

        $existing = $requiredTest->document;
        if ($existing) {
            Storage::disk($disk)->delete($existing->file_path);
        }

        $path = "ape/{$requiredTest->ape_record_id}/".$file->hashName();
        $this->storage->put($path, $file->get());

        return ApeDocument::updateOrCreate(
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
    }
}
