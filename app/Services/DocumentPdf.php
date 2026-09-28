<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Response;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The PDF half of the paperwork.
 *
 * The owner, 28 September 2026: a document must be **both** — printable from
 * the office printer, and a file he can send on WhatsApp or by email. The print
 * views already exist and print beautifully from a browser; this renders the
 * same presenters to a PDF the server can hand out as a file.
 *
 * Why a second template rather than the same view twice: the print views are
 * built with flexbox and CSS grid, which is right for a browser and outside
 * what a PDF library can do. Each document therefore has one presenter (the
 * facts), one print view (the browser's own print dialog) and one PDF template
 * (tables, which is what a PDF library renders properly). The three can never
 * disagree about a figure because the figures come from one place.
 *
 * The Chinese face matters here in a way it does not on the web: a browser
 * falls back to whatever the phone has, a PDF cannot. The warehouse is in
 * Guangzhou and names, addresses and goods descriptions arrive in Chinese, so
 * the font is subset to GB2312 — every common simplified character — and both
 * weights are registered. mPDF subsets it again per document, so a finished
 * bill is still ~12 KB.
 */
class DocumentPdf
{
    /** The family name every PDF template asks for. */
    public const FONT = 'spanhaul';

    public function render(string $view, array $data, string $filename, bool $download = true): Response
    {
        $company = $data['company'] ?? null;
        $title = $data['documentTitle'] ?? 'Document';

        $mpdf = $this->engine((string) $title, $company?->name);

        $mpdf->SetHTMLFooter(
            '<table style="width:100%;border-top:0.4pt solid #dcd4c6;font-family:'.self::FONT.';font-size:8pt;color:#6f767d">'
            .'<tr><td style="padding-top:3pt">'.e(($company?->name ?: 'Spanhaul')).' · '.e($title)
            .'</td><td style="text-align:right;padding-top:3pt">Page {PAGENO} / {nbpg}</td></tr></table>'
        );

        $mpdf->WriteHTML(view($view, $data)->render());

        $body = $mpdf->Output($filename, Destination::STRING_RETURN);

        return response($body, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($body),
            // A document reprinted after a payment must show the payment, and a
            // bill must never sit in a shared cache.
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** The configured engine — one place knows where the fonts live. */
    public function engine(string $title = '', ?string $company = null): Mpdf
    {
        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $fontDir = array_merge(
            (new ConfigVariables())->getDefaults()['fontDir'],
            [resource_path('fonts/pdf')],
        );

        $fontData = (new FontVariables())->getDefaults()['fontdata'];
        $fontData[self::FONT] = [
            'R' => 'SpanhaulCJK-PDF-400.ttf',
            'B' => 'SpanhaulCJK-PDF-700.ttf',
        ];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tempDir,
            'fontDir' => $fontDir,
            'fontdata' => $fontData,
            'default_font' => self::FONT,
            'default_font_size' => 10,
            'margin_left' => 13,
            'margin_right' => 13,
            'margin_top' => 12,
            'margin_bottom' => 16,
            'margin_footer' => 6,
            'useSubstitutions' => false,
        ]);

        if ($title !== '') {
            $mpdf->SetTitle($title.($company ? ' · '.$company : ''));
        }
        $mpdf->SetCreator('Spanhaul');
        if ($company) {
            $mpdf->SetAuthor($company);
        }

        return $mpdf;
    }
}
