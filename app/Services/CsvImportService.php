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
     * @param  callable(array<string, mixed> $row): (string|null)  $onValid  Return a skip reason, or null to accept.
     * @return array{created: int, skipped: int, errors: array<int, array{row: int, errors: array<int, string>}>}
     */
    public function import(UploadedFile $file, array $rules, callable $onValid): array
    {
        $handle = fopen($file->getRealPath(), 'r');

        $header = fgetcsv($handle);
        $header = array_map(fn ($column) => trim((string) $column), $header ?: []);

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
            $data = array_map(fn ($value) => $value === '' ? null : trim((string) $value), $data);

            $validator = Validator::make($data, $rules);

            if ($validator->fails()) {
                $skipped++;
                $errors[] = [
                    'row' => $lineNumber,
                    'errors' => $validator->errors()->all(),
                ];

                continue;
            }

            $skipReason = $onValid($validator->validated());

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
}
