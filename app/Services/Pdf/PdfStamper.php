<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use setasign\Fpdi\PdfParser\StreamReader;
use Throwable;

/**
 * Marks a PDF as coming from this site: a large, faint, horizontal watermark with the site's address across the middle
 * of every page, and a black "Visit … for more information" line at the bottom. The original page is imported untouched and the
 * marks are drawn see-through on top, so text and pictures stay readable (scanned pages included).
 *
 * The free FPDI parser cannot read some PDFs (compressed cross-reference tables, PDF 1.5+, or encrypted files);
 * those are kept as they are and the failure is logged.
 */
class PdfStamper
{
    private const WATERMARK_OPACITY = 0.14;

    private const WATERMARK_WIDTH_SHARE = 0.6;

    private const FOOTER_FONT_SIZE = 9;

    /**
     * Stamps the PDF at this path in place. Returns false (and leaves the file alone) when it can't be read.
     */
    public function stamp(string $path, ?string $siteName = null): bool
    {
        $stamped = $this->compose($path, $siteName ?? $this->siteName(), $path);

        return $stamped !== null && file_put_contents($path, $stamped) !== false;
    }

    /**
     * The stamped copy of a PDF, or the PDF as it was when it can't be read.
     */
    public function stampContent(string $pdf, ?string $title = null): string
    {
        return $this->compose(StreamReader::createByString($pdf), $this->siteName(), 'generated or downloaded file', $title) ?? $pdf;
    }

    /**
     * Whether the PDF was stamped before (its creator is this site).
     */
    public function isStamped(string $pdf): bool
    {
        return str_contains($pdf, '/Creator ('.$this->siteName().')');
    }

    private function compose(string|StreamReader $source, string $siteName, string $label, ?string $title = null): ?string
    {
        try {
            $pdf = new TransparentFpdi;
            $pdf->SetAutoPageBreak(false);
            $pdf->SetCreator($siteName);

            if ($title !== null) {
                $pdf->SetTitle($title);
            }

            $pageCount = $pdf->setSourceFile($source);

            for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
                $template = $pdf->importPage($pageNumber);
                $size = $pdf->getTemplateSize($template);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($template);
                $this->drawWatermark($pdf, $siteName, $size['width'], $size['height']);
                $this->drawFooter($pdf, $siteName, $size['width'], $size['height']);
            }

            return $pdf->Output('S');
        } catch (Throwable $exception) {
            Log::warning('PDF left unstamped: '.$exception->getMessage(), ['path' => $label]);

            return null;
        }
    }

    /**
     * The address shown on the pages: the host of APP_URL without "www." (e.g. muallam.com).
     */
    public function siteName(): string
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        return Str::after($host, 'www.') ?: (string) config('app.name');
    }

    private function drawWatermark(TransparentFpdi $pdf, string $text, float $width, float $height): void
    {
        $pdf->SetFont('Helvetica', 'B', 10);
        $fontSize = 10 * ($width * self::WATERMARK_WIDTH_SHARE) / max(1.0, $pdf->GetStringWidth($text));
        $pdf->SetFont('Helvetica', 'B', $fontSize);
        $pdf->SetTextColor(120, 120, 120);

        $pdf->setOpacity(self::WATERMARK_OPACITY);
        $textWidth = $pdf->GetStringWidth($text);
        // Text() places the baseline; a third of the font size (pt → mm) centres the letters on the page.
        $pdf->Text(($width - $textWidth) / 2, $height / 2 + ($fontSize * 0.3528) / 3, $text);
        $pdf->setOpacity(1);
    }

    private function drawFooter(TransparentFpdi $pdf, string $siteName, float $width, float $height): void
    {
        $line = 'Visit '.$siteName.' for more information';

        $pdf->SetFont('Helvetica', '', self::FOOTER_FONT_SIZE);
        $pdf->SetTextColor(0, 0, 0);
        $lineWidth = $pdf->GetStringWidth($line);
        $pdf->Text(($width - $lineWidth) / 2, $height - 5, $line);
        $pdf->Link(($width - $lineWidth) / 2, $height - 9, $lineWidth, 6, 'https://'.$siteName);
    }
}
