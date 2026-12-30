<?php

namespace App\Console\Commands;

use App\Statements\Cib\CibStatementParser;
use App\Statements\PdfText;
use App\Statements\StatementException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('budget:statement-check {paths* : CIB monthly statement PDF files}')]
#[Description('Check CIB statement PDFs: prints only item counts, periods and the balance check, never statement text or file names')]
class CheckStatementCommand extends Command
{
    public function handle(PdfText $pdf, CibStatementParser $parser): int
    {
        /** @var list<string> $paths */
        $paths = $this->argument('paths');
        $failed = false;

        foreach ($paths as $index => $path) {
            $n = $index + 1;

            try {
                $statement = $parser->parse($pdf->words($path));
                $this->line("{$n}. fájl: ".count($statement->items)." tétel, {$statement->periodFrom} – {$statement->periodTo}, egyenleg rendben");
            } catch (StatementException $e) {
                $failed = true;
                $this->line("{$n}. fájl: hiba – {$e->getMessage()}");
            } catch (Throwable $e) {
                $failed = true;
                $this->line("{$n}. fájl: hiba – ".class_basename($e));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
