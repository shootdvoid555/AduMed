<?php

namespace App\Console\Commands;

use App\Models\ApeDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Finds ape_documents rows whose file_path no longer exists on the
 * configured disk — the state left behind by uploads that landed on
 * Render's ephemeral local disk before APE_DOCUMENTS_DISK was switched to
 * s3. Those rows still show a filename in the UI but 500 on download since
 * there is nothing left to stream.
 */
class CleanBrokenApeDocumentsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ape:clean-broken-documents
        {--delete : Delete the broken rows instead of just listing them}
        {--disk= : Disk to check against (defaults to the ape.documents_disk config)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Find (and optionally delete) ape_documents rows whose file no longer exists on disk.';

    public function handle(): int
    {
        $disk = $this->option('disk') ?: config('ape.documents_disk');

        $documents = ApeDocument::query()->with('requiredTest.record')->get();

        $broken = $documents->filter(fn (ApeDocument $document) => ! Storage::disk($disk)->exists($document->file_path));

        if ($broken->isEmpty()) {
            $this->info("No broken ape_documents rows found on disk [{$disk}].");

            return self::SUCCESS;
        }

        $this->warn("Found {$broken->count()} ape_documents row(s) on disk [{$disk}] with no file behind them:");

        $this->table(
            ['id', 'required_test_id', 'academic_year', 'patient', 'filename', 'uploaded_at'],
            $broken->map(fn (ApeDocument $document) => [
                $document->id,
                $document->ape_required_test_id,
                $document->requiredTest?->record?->academic_year,
                $document->requiredTest?->record?->employee_number
                    ?? $document->requiredTest?->record?->student_number,
                $document->original_filename,
                $document->uploaded_at?->toDateTimeString(),
            ]),
        );

        if (! $this->option('delete')) {
            $this->line('Re-run with --delete to remove these rows so the affected lab tests show as "not uploaded" again.');

            return self::SUCCESS;
        }

        $ids = $broken->pluck('id');
        ApeDocument::query()->whereIn('id', $ids)->delete();

        $this->info("Deleted {$ids->count()} broken ape_documents row(s). Affected patients will need to re-upload those documents.");

        return self::SUCCESS;
    }
}
