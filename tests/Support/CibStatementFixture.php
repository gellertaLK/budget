<?php

namespace Tests\Support;

use App\Statements\PdfWord;

/**
 * Builds the positioned words of an invented CIB monthly statement with the geometry of the real ones:
 * 5.0 pt per character, lines 9.0 pt apart, the page head, the column header, the footer and the summary block.
 * Balances and the closing balance are computed from the opening balance and the item amounts.
 */
final class CibStatementFixture
{
    private const CHAR = 5.0;

    private const LINE = 9.0;

    private const LINES_PER_PAGE = 40;

    private const DATE_X = 17.0;

    private const TEXT_X = 79.4;

    private const VALUE_X = 99.2;

    private const MARKER_X = 22.7;

    private const AMOUNT_RIGHT = 476.3;

    private const BALANCE_RIGHT = 569.8;

    private const OPENING_RIGHT = 568.4;

    private const FIRST_HEADER_Y = 302.1;

    private const LATER_HEADER_Y = 100.5;

    private const FOOTER_Y = 778.0;

    private string $currency = 'HUF';

    private int $closingShift = 0;

    /** @var list<array{bookedOn: string, valueDate: string, text: string, amount: int, lines: list<string>, balance: bool, balanceShift: int}> */
    private array $items = [];

    /** @var list<array{after: int, carry: int}> */
    private array $breaks = [];

    private function __construct(
        private readonly string $iban,
        private readonly string $from,
        private readonly string $to,
        private readonly int $openingMinor,
    ) {}

    /** Dates as Y-m-d; the IBAN with or without spaces. */
    public static function new(string $iban, string $from, string $to, int $openingMinor): self
    {
        return new self(str_replace(' ', '', $iban), $from, $to, $openingMinor);
    }

    /** @param list<string> $lines The description lines from the second line on. */
    public function item(string $bookedOn, string $valueDate, string $text, int $amountMinor, array $lines): self
    {
        $this->items[] = [
            'bookedOn' => $bookedOn,
            'valueDate' => $valueDate,
            'text' => $text,
            'amount' => $amountMinor,
            'lines' => $lines,
            'balance' => true,
            'balanceShift' => 0,
        ];

        return $this;
    }

    /** Whether the last item prints its balance. */
    public function withBalance(bool $printed): self
    {
        $this->items[array_key_last($this->items)]['balance'] = $printed;

        return $this;
    }

    /** Prints the last item's balance off by the given amount. */
    public function breakBalance(int $minor): self
    {
        $this->items[array_key_last($this->items)]['balanceShift'] = $minor;

        return $this;
    }

    /** Prints the closing balance off by the given amount. */
    public function breakClosing(int $minor): self
    {
        $this->closingShift = $minor;

        return $this;
    }

    public function currency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    /** Starts a new page here; the last $carry lines of the item before move to the new page with it. */
    public function pageBreak(int $carry = 0): self
    {
        $this->breaks[] = ['after' => count($this->items), 'carry' => $carry];

        return $this;
    }

    /** The statement as a tiny PDF (see MiniPdf), for tests that go through pdftotext. */
    public function pdf(): string
    {
        $words = $this->words();

        return MiniPdf::make(
            array_map(fn (PdfWord $word) => [$word->page, $word->x, $word->y, $word->text], $words),
            max(array_map(fn (PdfWord $word) => $word->page, $words)),
        );
    }

    /** @return list<PdfWord> */
    public function words(): array
    {
        $words = [];
        $page = 1;
        $y = $this->head($words, $page);
        $used = 0;

        foreach ($this->rows() as $row) {
            if ($row === null || $used === self::LINES_PER_PAGE) {
                if ($used === 0) {
                    continue;
                }

                $this->footer($words, $page);
                $page++;
                $y = $this->head($words, $page);
                $used = 0;
            }

            if ($row === null) {
                continue;
            }

            foreach ($row as [$x, $text]) {
                $this->word($words, $page, $x, $y, $text);
            }
            $y += self::LINE;
            $used++;
        }

        if ($used + 8 > self::LINES_PER_PAGE) {
            $this->footer($words, $page);
            $page++;
            $y = $this->head($words, $page);
        }

        $this->summary($words, $page, $y);
        $this->footer($words, $page);

        return $words;
    }

    /**
     * The item lines in order; null marks a page break.
     *
     * @return list<list<array{0: float, 1: string}>|null>
     */
    private function rows(): array
    {
        $rows = [];
        $running = $this->openingMinor;

        foreach ($this->items as $index => $item) {
            $running += $item['amount'];

            $first = [[self::DATE_X, $this->date($item['bookedOn'])], ...$this->text(self::TEXT_X, $item['text'])];
            $first[] = $this->right(self::AMOUNT_RIGHT, $this->money($item['amount']));
            if ($item['balance']) {
                $first[] = $this->right(self::BALANCE_RIGHT, $this->money($running + $item['balanceShift']));
            }
            $rows[] = $first;

            $lines = $item['lines'];
            $rows[] = [[self::DATE_X, $this->date($item['valueDate'])], ...$this->text(self::TEXT_X, array_shift($lines) ?? '')];
            foreach ($lines as $line) {
                $rows[] = $this->text(self::TEXT_X, $line);
            }

            foreach ($this->breaks as $break) {
                if ($break['after'] === $index + 1) {
                    array_splice($rows, count($rows) - $break['carry'], 0, [null]);
                }
            }
        }

        return $rows;
    }

    /**
     * Writes the page head and the column header; returns the y of the first item line.
     *
     * @param  list<PdfWord>  $words
     */
    private function head(array &$words, int $page): float
    {
        $account = implode('-', str_split(substr($this->iban, 4), 8));
        $period = $this->date($this->from, false).' - '.$this->date($this->to);

        if ($page === 1) {
            $this->line($words, $page, 200.0, [[self::DATE_X, 'SZÁMLA:'], [self::VALUE_X, $account]]);
            $this->line($words, $page, 209.0, [[self::DATE_X, 'IDŐSZAK:'], [self::VALUE_X, $period]]);
            $this->line($words, $page, 218.0, [[self::DATE_X, 'DEVIZANEM:'], [self::VALUE_X, $this->currency]]);
            $this->line($words, $page, 227.0, [[self::DATE_X, 'IBAN SZÁM:'], [self::VALUE_X, implode(' ', str_split($this->iban, 4))]]);
            $header = self::FIRST_HEADER_Y;
        } else {
            $this->line($words, $page, 60.0, [[self::DATE_X, 'SZÁMLA:'], [self::VALUE_X, $account]]);
            $this->line($words, $page, 69.0, [[self::DATE_X, 'IDŐSZAK:'], [self::VALUE_X, $period]]);
            $header = self::LATER_HEADER_Y;
        }

        $this->line($words, $page, $header, [[self::DATE_X, 'KÖNYVELÉSI/'], [self::TEXT_X, 'TRANZAKCIÓK'], [412.3, 'TERHELÉSEK(-)/'], [525.4, 'EGYENLEG']]);
        $this->line($words, $page, $header + 9.3, [[self::DATE_X, 'ÉRTÉKNAP'], [423.4, 'JÓVÁÍRÁSOK']]);

        $first = $header + 28.0;
        if ($page === 1) {
            $this->line($words, $page, $first - self::LINE, [[self::MARKER_X, 'NYITÓ EGYENLEG:'], $this->right(self::OPENING_RIGHT, $this->money($this->openingMinor))]);
        }

        return $first;
    }

    /**
     * The end marker, the closing balance and summary text with numbers and dates that are not items.
     *
     * @param  list<PdfWord>  $words
     */
    private function summary(array &$words, int $page, float $y): void
    {
        $amounts = array_column($this->items, 'amount');
        $debits = -array_sum(array_filter($amounts, fn (int $amount) => $amount < 0));
        $credits = array_sum(array_filter($amounts, fn (int $amount) => $amount > 0));
        $closing = $this->openingMinor + array_sum($amounts) + $this->closingShift;

        $this->line($words, $page, $y, [
            [self::MARKER_X, 'ÖSSZESEN FORGALOM'], [192.6, 'TERHELÉS:'], [263.1, '-'], [268.0, $this->money($debits)],
            [442.3, 'JÓVÁÍRÁS:'], [523.1, $this->money($credits)],
        ]);
        $this->line($words, $page, $y + 19.0, [[343.0, 'ZÁRÓ EGYENLEG:'], $this->right(self::BALANCE_RIGHT, $this->money($closing))]);
        $this->line($words, $page, $y + 28.0, [[self::MARKER_X, 'HITELKERET:'], $this->right(self::AMOUNT_RIGHT, '500.000,00')]);
        $this->line($words, $page, $y + 37.0, [[self::MARKER_X, 'ÜGYLETI KAMAT:'], [412.3, '9,9999%']]);
        $this->line($words, $page, $y + 46.0, [[self::DATE_X, '2026.08.01.'], [self::TEXT_X, 'Kamatváltozás; tájékoztató'], $this->right(self::AMOUNT_RIGHT, '1.000,00'), $this->right(self::BALANCE_RIGHT, '2.000,00')]);
        $this->line($words, $page, $y + 55.0, [[self::DATE_X, '2026.08.01.'], [self::TEXT_X, 'Részletek a honlapon.']]);
    }

    /** @param list<PdfWord> $words */
    private function footer(array &$words, int $page): void
    {
        $this->line($words, $page, self::FOOTER_Y, [[56.7, 'CIB Bank Zrt. Minta utca 1.']]);
        $this->line($words, $page, self::FOOTER_Y + 9.0, [[530.0, "$page. oldal"]]);
    }

    /**
     * @param  list<PdfWord>  $words
     * @param  list<array{0: float, 1: string}>  $segments  [x, text] — a text of several words continues one slot after each word
     */
    private function line(array &$words, int $page, float $y, array $segments): void
    {
        foreach ($segments as [$x, $text]) {
            foreach ($this->text($x, $text) as [$wordX, $word]) {
                $this->word($words, $page, $wordX, $y, $word);
            }
        }
    }

    /** @return list<array{0: float, 1: string}> */
    private function text(float $x, string $text): array
    {
        $placed = [];
        foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $placed[] = [$x, $word];
            $x += self::CHAR * (mb_strlen($word) + 1);
        }

        return $placed;
    }

    /** @return array{0: float, 1: string} */
    private function right(float $xMax, string $word): array
    {
        return [$xMax - self::CHAR * mb_strlen($word), $word];
    }

    /** @param list<PdfWord> $words */
    private function word(array &$words, int $page, float $x, float $y, string $text): void
    {
        $words[] = new PdfWord($page, round($x, 1), round($y, 1), round($x + self::CHAR * mb_strlen($text), 1), $text);
    }

    private function date(string $date, bool $dot = true): string
    {
        return str_replace('-', '.', $date).($dot ? '.' : '');
    }

    private function money(int $minor): string
    {
        $abs = abs($minor);

        return ($minor < 0 ? '-' : '').number_format(intdiv($abs, 100), 0, '', '.').','.sprintf('%02d', $abs % 100);
    }
}
