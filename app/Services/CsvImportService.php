<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class CsvImportService
{
    /**
     * Parse an uploaded CSV, validate each row against $rules, and hand valid
     * rows to $onValid one at a time. Invalid or duplicate rows are skipped
     * and reported instead of aborting the whole file, since a single typo
     * in a 100-row supplier list should not force a full re-upload.
     *
     * @param  array<string, mixed>  $rules
     * @param  callable(array<string, mixed> $row, int $lineNumber): (string|null)  $onValid  Return a skip reason, or null to accept. The line number is the row's 1-based position in the file, header included (existing callers that only declare the $row parameter are unaffected).
     * @return array{created: int, skipped: int, errors: array<int, array{row: int, errors: array<int, string>}>}
     */
    public function import(UploadedFile $file, array $rules, callable $onValid, array $messages = []): array
    {
        $handle = fopen($file->getRealPath(), 'r');

        $header = fgetcsv($handle);
        $header = array_map(fn ($column) => $this->normalizeCell((string) $column), $header ?: []);

        $created = 0;
        $skipped = 0;
        $errors = [];
        $lineNumber = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $lineNumber++;

            if (count(array_filter($row, fn ($value) => $value !== null && $value !== '')) === 0) {
                continue;
            }

            $data = array_combine(
                $header,
                array_pad($row, count($header), null),
            );
            $data = array_map(function ($value) {
                $value = $this->normalizeCell((string) $value);

                return $value === '' ? null : $value;
            }, $data);

            $validator = Validator::make($data, $rules, $messages);

            if ($validator->fails()) {
                $skipped++;
                $errors[] = [
                    'row' => $lineNumber,
                    'errors' => $validator->errors()->all(),
                ];

                continue;
            }

            $skipReason = $onValid($validator->validated(), $lineNumber);

            if ($skipReason !== null) {
                $skipped++;
                $errors[] = [
                    'row' => $lineNumber,
                    'errors' => [$skipReason],
                ];

                continue;
            }

            $created++;
        }

        fclose($handle);

        return [
            'created' => $created,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Excel-exported CSVs routinely carry a leading UTF-8 BOM, non-breaking
     * spaces (U+00A0) in place of regular ones, and Windows-1252 bytes for
     * accented characters. None of that is visible to whoever opens the
     * sheet, but it survives a plain trim() — and a single hidden character
     * silently makes a name or email that no longer matches what anyone
     * types or searches for.
     */
    private function normalizeCell(string $value): string
    {
        // Byte-order mark, wherever it lands (start of file, or reused as a
        // literal character if a prior save round-tripped through it).
        $value = str_replace("\xEF\xBB\xBF", '', $value);

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        // Unicode whitespace variants Excel likes to insert (non-breaking
        // space, thin space, etc.) collapsed down to a plain ASCII space.
        $value = preg_replace('/[\x{00A0}\x{2000}-\x{200B}\x{202F}\x{FEFF}]/u', ' ', $value) ?? $value;

        // Smart quotes/dashes Excel autocorrects to, normalized to their
        // plain ASCII equivalents so names round-trip predictably.
        $value = strtr($value, [
            '’' => "'", '‘' => "'",
            '“' => '"', '”' => '"',
            '–' => '-', '—' => '-',
        ]);

        // Collapse any run of whitespace (now all plain spaces) to one, and
        // trim the ends.
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }
}
