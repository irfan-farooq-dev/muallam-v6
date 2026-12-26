<?php

namespace App\Services\Pdf;

use App\Enums\Course\CourseDeliveryMode;
use App\Models\Course\CourseCertificate;
use FPDF;

/**
 * Draws a course certificate as a one-page landscape A4 PDF with FPDF. It is drawn fresh for each download from the
 * certificate's stored copy of the names, so nothing is kept on disk.
 *
 * FPDF's built-in fonts only cover Western European letters: other characters are transliterated where possible
 * (é stays é, “ ” become " "), and dropped otherwise.
 */
class CertificatePdf
{
    private const PAGE_WIDTH = 297;

    private const PAGE_HEIGHT = 210;

    /**
     * The site's accent blue (#0d6efd) and a dark ink for text.
     */
    private const ACCENT = [13, 110, 253];

    private const INK = [33, 37, 41];

    private const MUTED = [108, 117, 125];

    public function __construct(private readonly PdfStamper $stamper) {}

    public function render(CourseCertificate $certificate): string
    {
        $pdf = new FPDF('L', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $title = $this->text('Certificate: '.$certificate->course_title);
        $pdf->SetTitle($title);
        $pdf->SetCreator($this->stamper->siteName());
        $pdf->SetMargins(30, 20, 30);
        $pdf->AddPage();

        $this->drawFrame($pdf);
        $this->drawBody($pdf, $certificate);
        $this->drawFooter($pdf, $certificate);

        return $this->stamper->stampContent($pdf->Output('S'), $title);
    }

    public function fileName(CourseCertificate $certificate): string
    {
        return 'certificate-'.str($certificate->course_title)->slug()->limit(60, '').'-'.$certificate->code.'.pdf';
    }

    private function drawFrame(FPDF $pdf): void
    {
        $pdf->SetDrawColor(...self::ACCENT);
        $pdf->SetLineWidth(1.6);
        $pdf->Rect(10, 10, self::PAGE_WIDTH - 20, self::PAGE_HEIGHT - 20);
        $pdf->SetLineWidth(0.3);
        $pdf->Rect(14, 14, self::PAGE_WIDTH - 28, self::PAGE_HEIGHT - 28);
    }

    private function drawBody(FPDF $pdf, CourseCertificate $certificate): void
    {
        $width = self::PAGE_WIDTH - 60;

        $pdf->SetXY(30, 30);
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->SetTextColor(...self::ACCENT);
        $pdf->Cell($width, 8, $this->text(strtoupper((string) config('app.name'))), align: 'C');

        $pdf->SetXY(30, 46);
        $pdf->SetFont('Times', '', 34);
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell($width, 14, 'Certificate of Completion', align: 'C');

        $pdf->SetXY(30, 70);
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell($width, 6, 'This certifies that', align: 'C');

        $pdf->SetXY(30, 80);
        $this->fitFont($pdf, 'Times', 'BI', 30, $this->text($certificate->student_name), $width);
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell($width, 14, $this->text($certificate->student_name), align: 'C');

        $pdf->SetDrawColor(...self::MUTED);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(80, 96, self::PAGE_WIDTH - 80, 96);

        $pdf->SetXY(30, 102);
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell($width, 6, 'has completed the course', align: 'C');

        $pdf->SetXY(30, 112);
        $pdf->SetFont('Helvetica', 'B', 18);
        $pdf->SetTextColor(...self::INK);
        $pdf->MultiCell($width, 9, $this->text($certificate->course_title), align: 'C');

        $kind = $certificate->delivery_mode === CourseDeliveryMode::SelfPaced ? 'A self-paced course' : 'An instructor-led course';
        $taughtBy = $certificate->instructor_name ? ' by '.$certificate->instructor_name : '';
        $pdf->SetXY(30, $pdf->GetY() + 3);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell($width, 6, $this->text($kind.$taughtBy.' on '.$this->stamper->siteName()), align: 'C');
    }

    private function drawFooter(FPDF $pdf, CourseCertificate $certificate): void
    {
        $y = self::PAGE_HEIGHT - 48;

        $pdf->SetTextColor(...self::INK);
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->SetXY(40, $y);
        $pdf->Cell(80, 6, $certificate->issued_at->format('j F Y'), align: 'C');
        $pdf->SetXY(self::PAGE_WIDTH - 120, $y);
        $pdf->Cell(80, 6, $certificate->code, align: 'C');

        $pdf->SetDrawColor(...self::MUTED);
        $pdf->Line(45, $y + 8, 115, $y + 8);
        $pdf->Line(self::PAGE_WIDTH - 115, $y + 8, self::PAGE_WIDTH - 45, $y + 8);

        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY(40, $y + 10);
        $pdf->Cell(80, 5, 'Date issued', align: 'C');
        $pdf->SetXY(self::PAGE_WIDTH - 120, $y + 10);
        $pdf->Cell(80, 5, 'Certificate ID', align: 'C');

        $pdf->SetXY(30, self::PAGE_HEIGHT - 26);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell(self::PAGE_WIDTH - 60, 5, $this->text('Check this certificate at '.route('certificates.show', $certificate)), align: 'C');
    }

    /**
     * Shrinks the font until the text fits the width (long names).
     */
    private function fitFont(FPDF $pdf, string $family, string $style, float $size, string $text, float $width): void
    {
        $pdf->SetFont($family, $style, $size);

        while ($size > 14 && $pdf->GetStringWidth($text) > $width) {
            $size -= 1;
            $pdf->SetFont($family, $style, $size);
        }
    }

    /**
     * FPDF's core fonts use Windows-1252.
     */
    private function text(string $value): string
    {
        $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $value);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '', $value) : $converted;
    }
}
