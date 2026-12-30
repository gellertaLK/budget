<?php

namespace Tests\Unit\Statements;

use App\Statements\Cib\CibStatement;
use App\Statements\Cib\CibStatementParser;
use App\Statements\PdfWord;
use App\Statements\StatementException;
use PHPUnit\Framework\TestCase;
use Tests\Support\CibStatementFixture;

class CibStatementParserTest extends TestCase
{
    private function statement(): CibStatementFixture
    {
        return CibStatementFixture::new('HU12 3456 7890 1234 5678 9012 3456', '2026-07-01', '2026-07-31', 50000000);
    }

    private function threeItems(): CibStatementFixture
    {
        return $this->statement()
            ->item('2026-07-02', '2026-07-02', 'Kimenő azonnali utalás; IA25070100001', -1234500, ['11773016-12345678', 'Minta Bolt Kft.', 'Közlemény: rendelés 42'])
            ->item('2026-07-06', '2026-07-04', 'BANKKÁRTYA TERHELÉS; KT26070600002', -89900, ['1234 **** **** 5678', 'PÉLDA PÉKSÉG BUDAPEST'])
            ->item('2026-07-10', '2026-07-10', 'Bejövő jóváírás; BJ26071000003', 25000000, ['12345678-87654321-00000000', 'Teszt Elek', 'Közlemény: fizetés']);
    }

    private function parse(CibStatementFixture $fixture): CibStatement
    {
        return (new CibStatementParser)->parse($fixture->words());
    }

    /** @param list<PdfWord> $words */
    private function assertRefused(array $words, string $message): void
    {
        try {
            (new CibStatementParser)->parse($words);
            $this->fail('The statement should have been refused.');
        } catch (StatementException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function test_reads_the_head_and_items(): void
    {
        $statement = $this->parse($this->threeItems());

        $this->assertSame('HU12345678901234567890123456', $statement->iban);
        $this->assertSame('2026-07-01', $statement->periodFrom);
        $this->assertSame('2026-07-31', $statement->periodTo);
        $this->assertSame('HUF', $statement->currency);
        $this->assertSame(50000000, $statement->openingMinor);
        $this->assertSame(73675600, $statement->closingMinor);

        $this->assertCount(3, $statement->items);
        [$transfer, $card, $credit] = $statement->items;

        $this->assertSame([1, 2, 3], array_map(fn ($item) => $item->position, $statement->items));
        $this->assertSame(['2026-07-02', '2026-07-06', '2026-07-10'], array_map(fn ($item) => $item->bookedOn, $statement->items));
        $this->assertSame(['2026-07-02', '2026-07-04', '2026-07-10'], array_map(fn ($item) => $item->valueDate, $statement->items));
        $this->assertSame([-1234500, -89900, 25000000], array_map(fn ($item) => $item->amountMinor, $statement->items));
        $this->assertSame([48765500, 48675600, 73675600], array_map(fn ($item) => $item->balanceMinor, $statement->items));

        $this->assertSame('Kimenő azonnali utalás', $transfer->type);
        $this->assertSame('IA25070100001', $transfer->reference);
        $this->assertSame(['11773016-12345678', 'Minta Bolt Kft.', 'Közlemény: rendelés 42'], $transfer->lines);

        $this->assertSame('BANKKÁRTYA TERHELÉS', $card->type);
        $this->assertSame('KT26070600002', $card->reference);
        $this->assertSame(['1234 **** **** 5678', 'PÉLDA PÉKSÉG BUDAPEST'], $card->lines);

        $this->assertSame('Bejövő jóváírás', $credit->type);
        $this->assertSame(['12345678-87654321-00000000', 'Teszt Elek', 'Közlemény: fizetés'], $credit->lines);
    }

    public function test_the_fee_information_words_stay_in_the_lines(): void
    {
        $statement = $this->parse($this->statement()
            ->item('2026-07-15', '2026-07-15', 'Jutalék; JU26071500004', -15000, ['Azonnali utalás díja', 'Bank által megfizetett tranzakciós illeték: 0,97 HUF;']));

        $fee = $statement->items[0];
        $this->assertSame('Jutalék', $fee->type);
        $this->assertSame(-15000, $fee->amountMinor);
        $this->assertSame(49985000, $fee->balanceMinor);
        $this->assertSame(['Azonnali utalás díja', 'Bank által megfizetett tranzakciós illeték: 0,97 HUF;'], $fee->lines);
    }

    public function test_an_item_continues_on_the_next_page(): void
    {
        $statement = $this->parse($this->statement()
            ->item('2026-07-20', '2026-07-20', 'Kimenő normál utalás; NU26072000005', -500000, ['11773016-12345678', 'Minta Bolt Kft.', 'Közlemény: első rész', 'második rész'])
            ->pageBreak(2)
            ->item('2026-07-21', '2026-07-21', 'Bejövő jóváírás; BJ26072100006', 100000, ['Teszt Elek']));

        $this->assertCount(2, $statement->items);
        $this->assertSame(['11773016-12345678', 'Minta Bolt Kft.', 'Közlemény: első rész', 'második rész'], $statement->items[0]->lines);
        $this->assertSame(['Teszt Elek'], $statement->items[1]->lines);
        $this->assertSame(49600000, $statement->closingMinor);
    }

    public function test_the_value_date_line_may_start_the_next_page(): void
    {
        $statement = $this->parse($this->statement()
            ->item('2026-07-20', '2026-07-19', 'Bejövő jóváírás; BJ26072000007', 100000, ['Teszt Elek', 'Közlemény: ajándék'])
            ->pageBreak(2));

        $this->assertCount(1, $statement->items);
        $this->assertSame('2026-07-19', $statement->items[0]->valueDate);
        $this->assertSame(['Teszt Elek', 'Közlemény: ajándék'], $statement->items[0]->lines);
    }

    public function test_a_missing_balance_is_checked_at_the_next_printed_one(): void
    {
        $statement = $this->parse($this->statement()
            ->item('2026-07-02', '2026-07-02', 'Kimenő azonnali utalás; IA25070100001', -1234500, ['Minta Bolt Kft.'])
            ->item('2026-07-03', '2026-07-03', 'HITEL TÖRLESZTÉS; HT26070300008', -2000000, [])
            ->withBalance(false)
            ->item('2026-07-04', '2026-07-04', 'Bejövő jóváírás; BJ26070400009', 300000, ['Teszt Elek']));

        $this->assertCount(3, $statement->items);
        $this->assertNull($statement->items[1]->balanceMinor);
        $this->assertSame([], $statement->items[1]->lines);
        $this->assertSame(47065500, $statement->items[2]->balanceMinor);
    }

    public function test_a_wrong_balance_names_the_item(): void
    {
        $words = $this->statement()
            ->item('2026-07-02', '2026-07-02', 'Kimenő azonnali utalás; IA25070100001', -1234500, ['Minta Bolt Kft.'])
            ->item('2026-07-03', '2026-07-03', 'BANKKÁRTYA TERHELÉS; KT26070300010', -89900, ['PÉLDA PÉKSÉG BUDAPEST'])
            ->breakBalance(100)
            ->item('2026-07-04', '2026-07-04', 'Bejövő jóváírás; BJ26070400009', 300000, ['Teszt Elek'])
            ->words();

        $this->assertRefused($words, 'A(z) 2. tételnél nem jön ki az egyenleg.');
    }

    public function test_a_wrong_closing_balance_throws(): void
    {
        $this->assertRefused($this->threeItems()->breakClosing(100)->words(), 'A záró egyenleg nem jön ki a tételekből.');
    }

    public function test_a_foreign_currency_statement_is_refused(): void
    {
        $this->assertRefused($this->threeItems()->currency('EUR')->words(), 'Csak forintos kivonat tölthető be.');
    }

    public function test_a_non_cib_document_is_refused(): void
    {
        $invoice = [
            new PdfWord(1, 40.0, 60.0, 90.0, 'SZÁMLA'),
            new PdfWord(1, 40.0, 80.0, 70.0, 'Vevő:'),
            new PdfWord(1, 100.0, 80.0, 150.0, 'Minta'),
            new PdfWord(1, 155.0, 80.0, 175.0, 'Kft.'),
            new PdfWord(1, 40.0, 100.0, 95.0, '2026.07.01.'),
            new PdfWord(1, 40.0, 109.0, 95.0, '2026.07.02.'),
            new PdfWord(1, 420.0, 100.0, 476.3, '12.345,00'),
        ];
        $this->assertRefused($invoice, 'Ez nem CIB-számlakivonat.');

        $withoutIban = array_values(array_filter(
            $this->threeItems()->words(),
            fn (PdfWord $word) => ! in_array($word->text, ['IBAN', 'SZÁM:'], true),
        ));
        $this->assertRefused($withoutIban, 'Ez nem CIB-számlakivonat.');
    }

    public function test_summary_numbers_after_the_end_marker_are_ignored(): void
    {
        $words = $this->threeItems()->words();
        $texts = array_map(fn (PdfWord $word) => $word->text, $words);
        $this->assertContains('HITELKERET:', $texts);
        $this->assertContains('9,9999%', $texts);

        $statement = $this->parse($this->threeItems());

        $this->assertCount(3, $statement->items);
        $this->assertSame(73675600, $statement->closingMinor);
        $this->assertSame(['12345678-87654321-00000000', 'Teszt Elek', 'Közlemény: fizetés'], $statement->items[2]->lines);
    }
}
