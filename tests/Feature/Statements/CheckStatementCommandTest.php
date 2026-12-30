<?php

namespace Tests\Feature\Statements;

use App\Statements\PdfWord;
use Tests\Support\CibStatementFixture;
use Tests\Support\MiniPdf;
use Tests\TestCase;

class CheckStatementCommandTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'stm');
        file_put_contents($path, $contents);
        $this->paths[] = $path;

        return $path;
    }

    public function test_prints_counts_only(): void
    {
        $words = CibStatementFixture::new('HU12 3456 7890 1234 5678 9012 3456', '2026-07-01', '2026-07-31', 50000000)
            ->item('2026-07-02', '2026-07-02', 'Kimeno azonnali utalas; IA26070100001', -1234500, ['11773016-12345678', 'Minta Bolt Kft.', 'Kozlemeny: rendeles 42'])
            ->item('2026-07-10', '2026-07-09', 'Bejovo jovairas; BJ26071000003', 25000000, ['Teszt Elek', 'Kozlemeny: fizetes'])
            ->words();

        $pdf = MiniPdf::make(
            array_map(fn (PdfWord $word) => [$word->page, $word->x, $word->y, $word->text], $words),
            max(array_map(fn (PdfWord $word) => $word->page, $words)),
        );

        $this->artisan('budget:statement-check', ['paths' => [$this->tempFile($pdf), $this->tempFile('hello')]])
            ->expectsOutput('1. fájl: 2 tétel, 2026-07-01 – 2026-07-31, egyenleg rendben')
            ->expectsOutput('2. fájl: hiba – A fájl nem olvasható PDF.')
            ->doesntExpectOutputToContain('Minta')
            ->doesntExpectOutputToContain('Teszt')
            ->doesntExpectOutputToContain('IA26070100001')
            ->doesntExpectOutputToContain('HU12')
            ->doesntExpectOutputToContain('stm')
            ->assertFailed();
    }
}
