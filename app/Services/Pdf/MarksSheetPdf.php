<?php

namespace App\Services\Pdf;

use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseRosterEntry;
use App\Services\Course\CourseAttendance;
use App\Services\Course\StudentMarksSheet;
use FPDF;

/**
 * Draws a student's marks sheet as an A4 PDF with FPDF, fresh each time (nothing is kept on disk). Characters outside
 * Western European are transliterated or dropped, as on certificates.
 */
class MarksSheetPdf
{
    private const WIDTH = 180;

    private const ACCENT = [13, 110, 253];

    private const INK = [33, 37, 41];

    private const MUTED = [108, 117, 125];

    public function __construct(private readonly PdfStamper $stamper) {}

    /**
     * @param  array{course: Course, entry: CourseRosterEntry, result: array<string, mixed>|null, attendance: array<string, mixed>}  $sheet  from StudentMarksSheet::for()
     */
    public function render(array $sheet): string
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 18);
        $title = $this->text('Marks sheet: '.$sheet['entry']->roll_number);
        $pdf->SetTitle($title);
        $pdf->SetCreator($this->stamper->siteName());
        $pdf->SetDrawColor(222, 226, 230);
        $pdf->SetFillColor(241, 245, 249);
        $pdf->AddPage();

        $this->drawHeading($pdf, $sheet['course'], $sheet['entry']);
        $this->drawParts($pdf, $sheet['result']);
        $this->drawAttendance($pdf, $sheet['attendance']);

        $pdf->Ln(6);
        $this->font($pdf, '', 8, self::MUTED);
        $pdf->MultiCell(self::WIDTH, 4, $this->text('Marks as of '.now()->format('j F Y').'.'));

        return $this->stamper->stampContent($pdf->Output('S'), $title);
    }

    private function drawHeading(FPDF $pdf, Course $course, CourseRosterEntry $entry): void
    {
        $this->font($pdf, 'B', 16, self::ACCENT);
        $pdf->Cell(self::WIDTH, 8, 'Marks sheet', ln: 1);
        $this->font($pdf, 'B', 12);
        $pdf->MultiCell(self::WIDTH, 6, $this->text($entry->name.' - '.$entry->roll_number), align: 'L');
        $pdf->Ln(2);

        foreach (array_filter($course->classSheetDetails()) as $label => $value) {
            if ($label === 'Days') {
                continue;
            }

            $this->font($pdf, '', 9, self::MUTED);
            $pdf->Cell(35, 5, $this->text($label));
            $this->font($pdf, '', 9);
            $pdf->MultiCell(self::WIDTH - 35, 5, $this->text($value), align: 'L');
        }

        $pdf->Ln(4);
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function drawParts(FPDF $pdf, ?array $result): void
    {
        if ($result === null) {
            $this->font($pdf, '', 10);
            $pdf->Cell(self::WIDTH, 7, 'No marks yet.', ln: 1);

            return;
        }

        foreach ($result['assessments'] as $part) {
            $cell = $result['row']['parts'][$part->id];

            // A part's heading stays with its first marks.
            if ($pdf->GetY() > 255) {
                $pdf->AddPage();
            }

            $this->row($pdf, $part->name.' ('.$cell['detail'].')', $this->score($cell['score'], (float) $part->weight), 'B', true);

            foreach ($cell['items'] as $item) {
                $this->row($pdf, '     '.$item['title'].($item['counted'] ? '' : '  - not counted'), StudentMarksSheet::itemMark($item), '', false, $item['counted'] ? self::INK : self::MUTED);
            }

            if ($part->count_best && collect($cell['items'])->contains('counted', false)) {
                $this->row($pdf, "     The best {$part->count_best} count.", '', '', false, self::MUTED);
            }
        }

        if ($result['sessionalWeight'] > 0) {
            $this->row($pdf, 'Sessional (all categories)', $this->score($result['row']['sessional'], $result['sessionalWeight']), 'B', true);
        }

        $this->row($pdf, 'Total so far', $this->score($result['row']['total'], $result['weight']), 'B', true, self::ACCENT);
    }

    /**
     * @param  array{entry: CourseRosterEntry, presents: int, counted: int, percent: float|null}  $attendance
     */
    private function drawAttendance(FPDF $pdf, array $attendance): void
    {
        if ($attendance['percent'] === null) {
            return;
        }

        $pdf->Ln(4);
        $this->row($pdf, 'Attendance', "{$attendance['presents']} of {$attendance['counted']} classes (".CourseAttendance::percentLabel($attendance['percent']).'%)', 'B', true);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $color
     */
    private function row(FPDF $pdf, string $label, string $value, string $style, bool $fill, array $color = self::INK): void
    {
        $this->font($pdf, $style, 10, $color);
        $value = $this->fit($pdf, $this->text($value), 78);
        $valueWidth = max(35, $pdf->GetStringWidth($value) + 4);
        $pdf->Cell(self::WIDTH - $valueWidth, 7, $this->fit($pdf, $this->text($label), self::WIDTH - $valueWidth - 3), 'B', 0, 'L', $fill);
        $pdf->Cell($valueWidth, 7, $value, 'B', 1, 'R', $fill);
    }

    private function score(?float $score, float $weight): string
    {
        return ($score === null ? '-' : CourseAssessment::number($score)).' / '.CourseAssessment::number($weight);
    }

    /**
     * Cuts text that is too long for its cell.
     */
    private function fit(FPDF $pdf, string $text, float $width): string
    {
        if ($pdf->GetStringWidth($text) <= $width) {
            return $text;
        }

        while ($text !== '' && $pdf->GetStringWidth($text.'...') > $width) {
            $text = substr($text, 0, -1);
        }

        return $text.'...';
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $color
     */
    private function font(FPDF $pdf, string $style, float $size, array $color = self::INK): void
    {
        $pdf->SetFont('Helvetica', $style, $size);
        $pdf->SetTextColor(...$color);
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
