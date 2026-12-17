<?php

namespace App\Services;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * PDF generation with mPDF. FreeSerif (bundled with mPDF, GNU FreeFont) covers Devanagari,
 * and OpenType layout (OTL) is enabled so Hindi conjuncts and matras shape correctly.
 */
class PdfService
{
    public function render(string $html, ?string $watermark = null, string $orientation = 'P', ?string $title = null): string
    {
        $tmp = storage_path('app/mpdf-tmp');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => $orientation,
            'tempDir' => $tmp,
            'default_font' => 'freeserif',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 14, 'margin_bottom' => 16,
        ]);
        $mpdf->SetTitle($title ?? config('app.name'));
        $mpdf->SetAuthor(config('app.name'));
        $mpdf->SetCreator(config('app.name'));
        $mpdf->setFooter('{PAGENO} / {nbpg}');
        if ($watermark) {
            $mpdf->SetWatermarkText($watermark, 0.08);
            $mpdf->showWatermarkText = true;
        }
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    public function download(string $bytes, string $filename, bool $inline = true)
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
