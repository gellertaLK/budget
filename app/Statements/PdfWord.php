<?php

namespace App\Statements;

/** One word of a PDF page, positioned in points from the top-left corner (page numbers start at 1). */
final readonly class PdfWord
{
    public function __construct(
        public int $page,
        public float $x,
        public float $y,
        public float $xMax,
        public string $text,
    ) {}
}
