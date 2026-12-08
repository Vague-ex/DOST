<?php

namespace App\Support;

/**
 * Writes a small, valid PDF by hand: no library, because the only PDFs this
 * proof of concept produces are placeholders and page previews of a few
 * hundred bytes of text.
 *
 * ponytail: a real deposit's preview is cut from the uploaded file. Doing that
 * means a PDF toolchain (qpdf, or setasign/fpdi) to copy the first N pages.
 * Swap build() for that call when real documents are deposited; everything
 * else here stays the same.
 */
class PlaceholderPdf
{
    /**
     * @param  array<int, array<int, string>>  $pages  One array of lines per page.
     *                                                 A line opening with '*' is set bold.
     */
    public static function build(array $pages): string
    {
        $count = count($pages);
        $regular = 3 + 2 * $count;      // object number of /F1
        $bold = $regular + 1;           // object number of /F2

        $kids = $pageObjects = $streams = [];

        foreach ($pages as $i => $lines) {
            $kids[] = (3 + $i) . ' 0 R';
            $pageObjects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] '
                . '/Contents ' . (3 + $count + $i) . ' 0 R /Resources << /Font << '
                . '/F1 ' . $regular . ' 0 R /F2 ' . $bold . ' 0 R >> >> >>';

            $body = "BT /F1 11 Tf 72 720 Td 17 TL\n";
            foreach ($lines as $line) {
                $isBold = str_starts_with($line, '*');
                /* Helvetica is a byte-encoded font: a UTF-8 enye would print as
                   two wrong glyphs, so the text is folded to WinAnsi first. */
                $text = iconv('UTF-8', 'Windows-1252//TRANSLIT', $isBold ? substr($line, 1) : $line);
                $text = addcslashes($text, "()\\");
                $body .= ($isBold ? "/F2 12 Tf ($text) Tj /F1 11 Tf T*\n" : "($text) Tj T*\n");
            }
            $body .= 'ET';

            $streams[] = '<< /Length ' . strlen($body) . " >>\nstream\n" . $body . "\nendstream";
        }

        $objects = array_merge(
            [
                '<< /Type /Catalog /Pages 2 0 R >>',
                '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>',
            ],
            $pageObjects,
            $streams,
            [
                '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
                '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            ],
        );

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }

        $start = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n"
             . $start . "\n%%EOF";
    }
}
