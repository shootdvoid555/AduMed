<?php

namespace App\Services\Reports;

use Barryvdh\DomPDF\Facade\Pdf;

final class PdfExporter
{
    public function render(ReportDocument $doc, PageSetup $setup): \Barryvdh\DomPDF\PDF
    {
        // PHP stays off: embedded <script type="text/php"> would run any PHP that
        // reached the HTML. Page numbers are drawn on the canvas after rendering.
        $pdf = Pdf::loadView('reports.document', ['doc' => $doc, 'landscape' => $setup->orientation === 'landscape'])
            ->setPaper($setup->pdfPaper(), $setup->orientation)
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'Inter', 'isPhpEnabled' => false]);

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('Inter');
        $text = 'Page {PAGE_NUM} of {PAGE_COUNT}';
        $size = 8;
        $w = $dompdf->getFontMetrics()->getTextWidth($text, $font, $size);
        $canvas->page_text(($canvas->get_width() - $w) / 2, $canvas->get_height() - 30, $text, $font, $size);

        return $pdf;
    }
}
