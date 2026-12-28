<?php

namespace App\Services\Results;

use Barryvdh\DomPDF\Facade\Pdf;

class MarksheetPdf
{
    public function render(array $sheet): string
    {
        return Pdf::loadView('pdf.marksheet', compact('sheet'))->setPaper('a4', 'portrait')->setOptions([
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false,
            'defaultFont' => 'DejaVu Sans', 'chroot' => [public_path('images/branding')],
            'allowedProtocols' => ['data://' => ['rules' => []]],
        ])->output();
    }
}
