<?php

namespace App\Services\Reports;

use Barryvdh\DomPDF\Facade\Pdf;

final class PdfExporter
{
    public function render(ReportDocument $doc, PageSetup $setup): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('reports.document', ['doc' => $doc, 'landscape' => $setup->orientation === 'landscape'])
            ->setPaper($setup->pdfPaper(), $setup->orientation)
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'Inter', 'isPhpEnabled' => true]);
    }
}
