<?php

namespace App\Services\Results;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;

class MarksheetPdf
{
    public function render(array $sheet): string
    {
        if ($sheet['system'] === 'GPA') {
            // Reserve space for the closing section only when it fits on one page.
            $candidate = $this->document($sheet, true);
            $candidate->render();

            if ($candidate->getDomPDF()->getCanvas()->get_page_count() === 1) {
                return $candidate->output();
            }
        }

        return $this->document($sheet)->output();
    }

    private function document(array $sheet, bool $singlePageLayout = false): PdfDocument
    {
        return Pdf::loadView('pdf.marksheet', compact('sheet', 'singlePageLayout'))->setPaper('a4', 'portrait')->setOptions([
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false,
            'defaultFont' => 'DejaVu Sans', 'chroot' => [public_path('images/branding')],
            'allowedProtocols' => ['data://' => ['rules' => []]],
        ]);
    }
}
