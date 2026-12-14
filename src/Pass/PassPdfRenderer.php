<?php
declare(strict_types=1);

namespace Cvms\Pass;

/**
 * Pure-PHP zero-dependency PDF 1.4 Generator for Institutional Campus Visitor Passes (M-6).
 * Emits a valid single-page A4 document with standard Helvetica typography and crisp vector QR modules.
 */
final class PassPdfRenderer
{
    public function __construct(private QrMatrixEncoder $qrEncoder)
    {
    }

    public function renderPdfBinary(array $passData): string
    {
        $courtName  = (string) ($passData['court_name'] ?? 'Court Campus');
        $passNo     = (string) ($passData['pass_number'] ?? '');
        $appRef     = (string) ($passData['reference_number'] ?? '');
        $holderName = (string) ($passData['pass_holder_name'] ?? '');
        $catName    = (string) ($passData['category_name'] ?? '');
        $purpose    = (string) ($passData['purpose_name'] ?? '');
        $maskedId   = (string) ($passData['masked_gov_id'] ?? 'On Record');
        $validFrom  = (string) ($passData['valid_from_date'] ?? '');
        $validUntil = (string) ($passData['valid_until_date'] ?? '');
        $timeFrom   = substr((string) ($passData['valid_from_time'] ?? '09:30'), 0, 5);
        $timeUntil  = substr((string) ($passData['valid_until_time'] ?? '17:30'), 0, 5);
        $status     = (string) ($passData['effective_status'] ?? 'ACTIVE');
        $caseLabel  = (string) ($passData['case_summary_line'] ?? 'Not Applicable');
        $qrPayload  = (string) ($passData['qr_payload'] ?? '');

        $dateDisplay = ($validFrom === $validUntil) ? $validFrom : ($validFrom . ' to ' . $validUntil);

        $s = [];
        // Outer card border
        $s[] = '0.88 0.91 0.94 RG 1.2 w 36 330 523 470 re S';
        // Navy banner header (height 88)
        $s[] = '0.043 0.090 0.165 rg 36 712 523 88 re f';
        // Brass stripe
        $s[] = '0.706 0.482 0.106 rg 36 708 523 4 re f';

        // Banner texts
        $s[] = $this->pdfText('F1', 10, 0.98, 0.85, 0.60, 54, 774, strtoupper($courtName));
        $s[] = $this->pdfText('F2', 18, 1.0, 1.0, 1.0, 54, 748, 'CAMPUS VISITOR ENTRY PASS');
        $s[] = $this->pdfText('F2', 12, 1.0, 1.0, 1.0, 395, 764, $passNo);
        $s[] = $this->pdfText('F1', 9.5, 0.88, 0.94, 1.0, 395, 746, 'STATUS: ' . $status);
        $s[] = $this->pdfText('F1', 8.5, 0.80, 0.85, 0.92, 54, 725, 'Application Ref: ' . $appRef);

        // Structured Metadata rows on Left (x=54..355)
        $rows = [
            ['PASS HOLDER NAME',       $holderName],
            ['VISITOR CATEGORY',       $catName],
            ['VISIT PURPOSE',          $purpose],
            ['MASKED GOVERNMENT ID',   $maskedId !== '' ? $maskedId : 'Provided at Registration'],
            ['VALID VISIT DATE(S)',    $dateDisplay],
            ['VALID CAMPUS HOURS',     $timeFrom . ' - ' . $timeUntil . ' (Campus Entry/Exit Only)'],
            ['CASE / REFERENCE',       $caseLabel],
        ];

        $y = 674;
        foreach ($rows as [$lbl, $val]) {
            $s[] = $this->pdfText('F2', 7.5, 0.39, 0.45, 0.54, 54, $y, $lbl);
            $s[] = $this->pdfText('F1', 10.5, 0.05, 0.09, 0.16, 54, $y - 14, mb_substr($val, 0, 52));
            $y -= 39;
        }

        // Vector QR Box on Right (x=376..536)
        $s[] = '0.88 0.91 0.94 RG 0.8 w 374 470 166 196 re S';
        if ($status === 'ACTIVE' && $qrPayload !== '') {
            $matrix = $this->qrEncoder->encode($qrPayload);
            $dim = count($matrix);
            $boxSize = 142.0;
            $modSize = $boxSize / $dim;
            $qrOriginX = 386.0;
            $qrOriginY = 508.0 + $boxSize;

            $s[] = '0.043 0.090 0.165 rg';
            for ($my = 0; $my < $dim; $my++) {
                for ($mx = 0; $mx < $dim; $mx++) {
                    if ($matrix[$my][$mx]) {
                        $rx = $qrOriginX + ($mx * $modSize);
                        $ry = $qrOriginY - (($my + 1) * $modSize);
                        $s[] = sprintf('%.2F %.2F %.2F %.2F re f', $rx, $ry, $modSize + 0.05, $modSize + 0.05);
                    }
                }
            }
            $s[] = $this->pdfText('F2', 8.0, 0.04, 0.09, 0.16, 392, 488, 'SINGLE QR FOR CAMPUS IN & OUT');
        } else {
            $s[] = $this->pdfText('F2', 11.0, 0.72, 0.11, 0.11, 392, 575, 'PASS NOT ACTIVE');
            $s[] = $this->pdfText('F1', 9.0, 0.39, 0.45, 0.54, 392, 558, 'Status: ' . $status);
        }

        // Gate Instructions Box (Bottom of Card)
        $s[] = '0.95 0.96 0.98 rg 37 332 521 56 re f';
        $s[] = $this->pdfText('F2', 8.5, 0.04, 0.09, 0.16, 54, 369, 'CAMPUS ENTRY & EXIT INSTRUCTIONS:');
        $s[] = $this->pdfText('F1', 8.5, 0.20, 0.25, 0.33, 54, 355, '1. Present this pass QR and your original government photo ID to Gate Police at entry and exit.');
        $s[] = $this->pdfText('F1', 8.5, 0.20, 0.25, 0.33, 54, 342, '2. Valid for court campus entry and exit gates only. QR code contains zero personal data.');

        $streamData = implode("\n", $s);

        return $this->buildSinglePagePdf($streamData);
    }

    private function pdfText(
        string $font,
        float $size,
        float $r,
        float $g,
        float $b,
        float $x,
        float $y,
        string $text
    ): string {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $clean = $ascii !== false ? $ascii : $text;
        $clean = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
        return sprintf(
            'BT /%s %.1F Tf %.3F %.3F %.3F rg 1 0 0 1 %.1F %.1F Tm (%s) Tj ET',
            $font,
            $size,
            $r,
            $g,
            $b,
            $x,
            $y,
            $clean
        );
    }

    private function buildSinglePagePdf(string $streamData): string
    {
        $objects = [
            1 => "<< /Type /Catalog /Pages 2 0 R >>",
            2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>",
            4 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
            5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>",
            6 => "<< /Length " . strlen($streamData) . " >>\nstream\n" . $streamData . "\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $num => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }

        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
