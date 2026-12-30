<?php

namespace Tests\Feature\Statements;

use App\Statements\PdfText;
use App\Statements\StatementException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Tests\Support\MiniPdf;
use Tests\TestCase;

class PdfTextTest extends TestCase
{
    private ?string $path = null;

    protected function tearDown(): void
    {
        if ($this->path !== null && is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    private function tempFile(string $contents): string
    {
        $this->path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($this->path, $contents);

        return $this->path;
    }

    public function test_words_come_with_page_and_position(): void
    {
        $path = $this->tempFile(MiniPdf::make([
            [1, 17.0, 100.0, '2026.07.13.'],
            [1, 79.4, 100.0, 'Jutalek;'],
            [2, 79.4, 50.0, 'Kozlemeny:'],
        ], 2));

        $words = (new PdfText)->words($path);

        $this->assertCount(3, $words);
        $this->assertSame([1, 1, 2], array_map(fn ($w) => $w->page, $words));
        $this->assertEqualsWithDelta(17.0, $words[0]->x, 0.5);
        $this->assertEqualsWithDelta($words[0]->y, $words[1]->y, 0.5);
        $this->assertSame(['2026.07.13.', 'Jutalek;', 'Kozlemeny:'], array_map(fn ($w) => $w->text, $words));
    }

    public function test_a_non_pdf_file_throws_a_hungarian_message(): void
    {
        $path = $this->tempFile('hello');

        $this->expectException(StatementException::class);
        $this->expectExceptionMessage('A fájl nem olvasható PDF.');

        (new PdfText)->words($path);
    }

    public function test_a_timeout_becomes_the_same_hungarian_message(): void
    {
        $path = $this->tempFile(MiniPdf::make([[1, 17.0, 100.0, 'Jutalek;']]));

        try {
            (new PdfText(0.001))->words($path);
            $this->fail('A timeout should have been reported.');
        } catch (StatementException $e) {
            $this->assertSame('A fájl nem olvasható PDF.', $e->getMessage());
            $this->assertInstanceOf(ProcessTimedOutException::class, $e->getPrevious());
        }
    }
}
