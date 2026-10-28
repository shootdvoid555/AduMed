<?php

namespace App\Services\Reports;

use Illuminate\Http\Request;

final class PageSetup
{
    public const PAPERS = ['letter', 'long', 'officio', 'a4'];

    public function __construct(
        public readonly string $paper = 'a4',
        public readonly string $orientation = 'portrait',
    ) {}

    public static function fromRequest(Request $request, string $defaultOrientation = 'portrait'): self
    {
        $paper = $request->query('paper');
        $orientation = $request->query('orientation');

        return new self(
            in_array($paper, self::PAPERS, true) ? $paper : 'a4',
            in_array($orientation, ['portrait', 'landscape'], true) ? $orientation : $defaultOrientation,
        );
    }

    /** DomPDF paper (points). */
    public function pdfPaper(): array|string
    {
        return match ($this->paper) {
            'letter' => [0, 0, 612, 792],
            'long' => [0, 0, 612, 1008],
            'officio' => [0, 0, 612, 936],
            default => 'a4',
        };
    }

    /** PhpSpreadsheet paper constant. */
    public function excelPaper(): int
    {
        return match ($this->paper) {
            'letter' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_LETTER,
            'long' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_LEGAL,
            'officio' => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_FOLIO,
            default => \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4,
        };
    }
}
