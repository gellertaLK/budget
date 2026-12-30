<?php

namespace Tests\Support;

use Illuminate\Support\Str;

/** Builds tiny valid PDFs (A4, Helvetica 6 pt) for parser tests; only invented text is ever put in them. */
final class MiniPdf
{
    private const PAGE_HEIGHT = 842;

    private const FONT_SIZE = 6;

    /** Distance from a word's top (what pdftotext reports as yMin) down to its baseline. */
    private const ASCENT = 4.3;

    /**
     * @param  list<array{0: int, 1: float, 2: float, 3: string}>  $texts  [page, x, yTop, text]
     */
    public static function make(array $texts, int $pages = 1): string
    {
        // Objects: 1 catalog, 2 pages, 3 font, then a page and a content stream per page.
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $kids = [];

        for ($page = 1; $page <= $pages; $page++) {
            $pageId = 2 + 2 * $page;
            $contentId = $pageId + 1;
            $kids[] = "$pageId 0 R";

            $content = '';
            foreach ($texts as [$textPage, $x, $yTop, $text]) {
                if ($textPage !== $page) {
                    continue;
                }

                $baseline = self::PAGE_HEIGHT - $yTop - self::ASCENT;
                $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], Str::ascii($text));
                $content .= sprintf("BT /F1 %d Tf %.2F %.2F Td (%s) Tj ET\n", self::FONT_SIZE, $x, $baseline, $escaped);
            }

            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents $contentId 0 R >>";
            $objects[$contentId] = '<< /Length '.strlen($content)." >>\nstream\n$content".'endstream';
        }

        $objects[2] = '<< /Type /Pages /Count '.$pages.' /Kids ['.implode(' ', $kids).'] >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer
<< /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
