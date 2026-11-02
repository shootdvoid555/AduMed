<?php

namespace App\Services\Ape;

use App\Models\ApeDocument;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToReadFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only place APE document bytes are written to or read from the
 * configured disk, so encryption at rest lives in one spot and works the same
 * on the local and S3-compatible disks (it only uses the Storage abstraction).
 *
 * Stored format: MAGIC . Crypt::encryptString($bytes) — AES-256-CBC with an
 * HMAC under APP_KEY. MAGIC can never begin a PDF, JPEG or PNG, so an
 * encrypted file is never mistaken for a plaintext document, and a file
 * carrying MAGIC that fails to decrypt is an error, never "probably plaintext".
 *
 * Key management: APP_KEY is the only key. Losing it makes every stored
 * document (and ape_records.remarks) unrecoverable, so keep a copy somewhere
 * other than the bucket. After rotating APP_KEY, put the old key in
 * APP_PREVIOUS_KEYS so existing files still decrypt; files are only re-keyed
 * when rewritten.
 */
class ApeDocumentStorage
{
    public const MAGIC = 'APEENC1:';

    public function disk(): string
    {
        return config('ape.documents_disk');
    }

    public function put(string $path, string $plaintext): void
    {
        $this->putStored($path, self::MAGIC.Crypt::encryptString($plaintext));
    }

    /**
     * Writes an already-encrypted payload. The disks run with throw=false, so a
     * failed write only returns false; surface it rather than carry on as if
     * the document had been saved.
     */
    public function putStored(string $path, string $stored): void
    {
        if (! Storage::disk($this->disk())->put($path, $stored)) {
            throw new RuntimeException('APE document could not be written to storage.');
        }
    }

    public static function isEncrypted(string $stored): bool
    {
        return str_starts_with($stored, self::MAGIC);
    }

    /**
     * Decrypts a stored payload. Throws DecryptException on tampered, corrupted or
     * wrong-key ciphertext, and when plaintext is found but not permitted.
     */
    public function decrypt(string $stored): string
    {
        if (self::isEncrypted($stored)) {
            return Crypt::decryptString(substr($stored, strlen(self::MAGIC)));
        }

        if (! config('ape.allow_plaintext_documents')) {
            throw new DecryptException('Unencrypted APE document rejected.');
        }

        return $stored;
    }

    /**
     * Raw stored bytes, or null only when the file is confirmed absent.
     *
     * Laravel's Storage::get() returns null for any read failure (throw=false),
     * so a provider error or timeout would look like a missing file. This goes
     * through the Flysystem driver instead: a failed read is only treated as
     * "missing" if a follow-up existence check says so; otherwise the storage
     * exception propagates.
     *
     * @throws FilesystemException
     */
    public function read(string $path): ?string
    {
        $driver = Storage::disk($this->disk())->getDriver();

        try {
            return $driver->read($path);
        } catch (UnableToReadFile $e) {
            if (! $driver->fileExists($path)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Deletes the document's file, failing the request when storage reports it
     * could not. The disks run with throw=false, so a failed delete only
     * returns false; callers run this inside the transaction that deletes the
     * row, so aborting rolls the row back and it keeps pointing at the file.
     */
    public function deleteOrFail(ApeDocument $document): void
    {
        if (! Storage::disk($this->disk())->delete($document->file_path)) {
            Log::error('APE document could not be deleted from storage.', ['ape_document_id' => $document->id]);

            abort(500, 'This document could not be deleted. Please try again.');
        }
    }

    /** The document's bytes, or null when the file is missing. */
    public function get(ApeDocument $document): ?string
    {
        $stored = $this->read($document->file_path);

        return $stored === null ? null : $this->decrypt($stored);
    }

    /**
     * Download response. 404 when the file is missing; 500 with a generic
     * message when it cannot be decrypted (details go to the log, never the client).
     */
    public function response(ApeDocument $document): Response
    {
        try {
            $contents = $this->get($document);
        } catch (DecryptException) {
            Log::error('APE document could not be decrypted.', ['ape_document_id' => $document->id]);

            abort(500, 'This document could not be read. Please contact the clinic.');
        } catch (FilesystemException) {
            Log::error('APE document could not be read from storage.', ['ape_document_id' => $document->id]);

            abort(500, 'This document could not be read. Please contact the clinic.');
        }

        abort_if($contents === null, 404, 'Document file not found.');

        // Sniff the real type from the bytes; the stored mime_type is client-supplied.
        $mime = finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $contents) ?: 'application/octet-stream';
        $filename = $document->original_filename;

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                $filename,
                preg_replace('/[^\x20-\x7e]|%|\\\\|\//', '_', $filename),
            ),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
