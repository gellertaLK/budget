<?php

namespace Tests\Unit\Categorization;

use App\Categorization\TextFold;
use PHPUnit\Framework\TestCase;

class TextFoldTest extends TestCase
{
    public function test_it_transliterates_uppercases_and_collapses_whitespace(): void
    {
        $this->assertSame('ARVIZTURO TUKOR', TextFold::fold("  Árvíztűrő\n tükör "));
    }

    public function test_null_gives_an_empty_string(): void
    {
        $this->assertSame('', TextFold::fold(null));
    }
}
