<?php

namespace App\Statements\Cib;

use App\Categorization\TextFold;
use App\Statements\PdfWord;
use App\Statements\StatementException;

/**
 * Reads a CIB monthly statement from the positioned words of its PDF and checks its balance chain.
 *
 * @phpstan-type Line array{page: int, y: float, words: non-empty-list<PdfWord>}
 * @phpstan-type Amount array{x: float, xMax: float, minor: int, indexes: list<int>}
 */
final class CibStatementParser
{
    private const LINE_TOLERANCE = 2.0;

    private const DATE_MAX_X = 75.0;

    private const AMOUNT_MIN_X = 380.0;

    private const BALANCE_GAP = 10.0;

    private const FOOTER_MAX_X = 70.0;

    private const FOOTER_MIN_Y = 770.0;

    /** Largest gap between a standalone minus sign and its number, or between two IBAN groups. */
    private const WORD_GAP = 15.0;

    private const NOT_CIB = 'Ez nem CIB-számlakivonat.';

    /** @param list<PdfWord> $words */
    public function parse(array $words): CibStatement
    {
        $lines = $this->lines($words);
        $headers = $this->columnHeaders($lines);
        $iban = $this->iban($lines);

        if ($headers === [] || $iban === null) {
            throw new StatementException(self::NOT_CIB);
        }

        $currency = $this->valueAfter($lines, 'DEVIZANEM:');
        if ($currency === null) {
            throw new StatementException(self::NOT_CIB);
        }
        if (TextFold::fold($currency) !== 'HUF') {
            throw new StatementException('Csak forintos kivonat tölthető be.');
        }

        $period = $this->period($lines);
        $opening = $this->amountAfter($lines, 'NYITO EGYENLEG:');
        [$itemLines, $end] = $this->itemLines($lines, $headers);
        $closing = $this->amountAfter(array_slice($lines, $end), 'ZARO EGYENLEG:') ?? $this->amountAfter($lines, 'ZARO EGYENLEG:');

        if ($period === null || $opening === null || $closing === null) {
            throw new StatementException(self::NOT_CIB);
        }

        $items = $this->items($itemLines, $headers);
        $this->checkChain($opening, $closing, $items);

        return new CibStatement($iban, $period[0], $period[1], 'HUF', $opening, $closing, $items);
    }

    /**
     * Groups the words into lines per page, top to bottom, each line left to right.
     *
     * @param  list<PdfWord>  $words
     * @return list<Line>
     */
    private function lines(array $words): array
    {
        usort($words, fn (PdfWord $a, PdfWord $b) => [$a->page, $a->y, $a->x] <=> [$b->page, $b->y, $b->x]);

        $lines = [];
        foreach ($words as $word) {
            $last = array_key_last($lines);
            if ($last !== null && $lines[$last]['page'] === $word->page && abs($word->y - $lines[$last]['y']) <= self::LINE_TOLERANCE) {
                $lines[$last]['words'][] = $word;
            } else {
                $lines[] = ['page' => $word->page, 'y' => $word->y, 'words' => [$word]];
            }
        }

        foreach ($lines as &$line) {
            usort($line['words'], fn (PdfWord $a, PdfWord $b) => $a->x <=> $b->x);
        }

        return $lines;
    }

    /**
     * Per page: the y below which items start (the `ÉRTÉKNAP` header line) and the x of the `EGYENLEG` column.
     *
     * @param  list<Line>  $lines
     * @return array<int, array{start: float, balanceX: float}>
     */
    private function columnHeaders(array $lines): array
    {
        $headers = [];

        foreach ($lines as $index => $line) {
            if (isset($headers[$line['page']])) {
                continue;
            }

            $folded = array_map(fn (PdfWord $word) => TextFold::fold($word->text), $line['words']);
            $balance = array_search('EGYENLEG', $folded, true);
            if (! in_array('TRANZAKCIOK', $folded, true) || $balance === false) {
                continue;
            }

            $start = $line['y'];
            $next = $lines[$index + 1] ?? null;
            if ($next !== null && $next['page'] === $line['page'] && TextFold::fold($next['words'][0]->text) === 'ERTEKNAP') {
                $start = $next['y'];
            }

            $headers[$line['page']] = ['start' => $start, 'balanceX' => $line['words'][$balance]->x];
        }

        return $headers;
    }

    /**
     * The lines of the item region of every page, up to the end marker, and the index of the end marker in $lines.
     *
     * @param  list<Line>  $lines
     * @param  array<int, array{start: float, balanceX: float}>  $headers
     * @return array{0: list<Line>, 1: int}
     */
    private function itemLines(array $lines, array $headers): array
    {
        $footers = [];
        foreach ($lines as $line) {
            $first = $line['words'][0];
            if ($first->text === 'CIB' && $first->x < self::FOOTER_MAX_X && $first->y >= self::FOOTER_MIN_Y) {
                $footers[$line['page']] ??= $line['y'];
            }
        }

        $region = [];
        foreach ($lines as $index => $line) {
            $header = $headers[$line['page']] ?? null;
            if ($header === null || $line['y'] <= $header['start'] + self::LINE_TOLERANCE || $line['y'] >= ($footers[$line['page']] ?? INF)) {
                continue;
            }

            if ($line['words'][0]->x < self::DATE_MAX_X && $this->labelEnd($line['words'], 'OSSZESEN FORGALOM') === 2) {
                return [$region, $index];
            }

            $region[] = $line;
        }

        return [$region, count($lines)];
    }

    /**
     * @param  list<Line>  $lines
     * @param  array<int, array{start: float, balanceX: float}>  $headers
     * @return list<CibStatementItem>
     */
    private function items(array $lines, array $headers): array
    {
        $items = [];
        $current = null;

        for ($i = 0, $count = count($lines); $i < $count; $i++) {
            $line = $lines[$i];
            $next = $lines[$i + 1] ?? null;

            if ($this->startsWithDate($line) && $next !== null && $this->startsWithDate($next)) {
                if ($current !== null) {
                    $items[] = $this->item(...$current);
                }

                $description = $this->join(array_slice($next['words'], 1));
                $current = [
                    'position' => count($items) + 1,
                    'first' => $line,
                    'balanceX' => $headers[$line['page']]['balanceX'],
                    'valueDate' => $this->date($next['words'][0]->text),
                    'lines' => $description === '' ? [] : [$description],
                ];
                $i++;

                continue;
            }

            if ($current !== null && $line['words'][0]->x >= self::DATE_MAX_X) {
                $current['lines'][] = $this->join($line['words']);
            }
        }

        if ($current !== null) {
            $items[] = $this->item(...$current);
        }

        return $items;
    }

    /**
     * @param  Line  $first
     * @param  list<string>  $lines
     */
    private function item(int $position, array $first, float $balanceX, string $valueDate, array $lines): CibStatementItem
    {
        $words = $first['words'];
        $amount = null;
        $balance = null;
        $used = [0];

        foreach ($this->amounts($words) as $found) {
            if ($found['x'] < self::AMOUNT_MIN_X) {
                continue;
            }

            if ($found['xMax'] <= $balanceX - self::BALANCE_GAP) {
                $amount = $found['minor'];
            } else {
                $balance = $found['minor'];
            }
            $used = [...$used, ...$found['indexes']];
        }

        if ($amount === null) {
            throw new StatementException("A(z) {$position}. tételnél nincs összeg.");
        }

        $text = $this->join(array_values(array_diff_key($words, array_flip($used))));
        $parts = explode(';', $text, 2);

        return new CibStatementItem(
            $position,
            $this->date($words[0]->text),
            $valueDate,
            trim($parts[0]),
            trim($parts[1] ?? ''),
            $amount,
            $balance,
            $lines,
        );
    }

    /** @param list<CibStatementItem> $items */
    private function checkChain(int $opening, int $closing, array $items): void
    {
        $running = $opening;

        foreach ($items as $item) {
            $running += $item->amountMinor;

            if ($item->balanceMinor !== null && $item->balanceMinor !== $running) {
                throw new StatementException("A(z) {$item->position}. tételnél nem jön ki az egyenleg.");
            }
        }

        if ($running !== $closing) {
            throw new StatementException('A záró egyenleg nem jön ki a tételekből.');
        }
    }

    /** @param list<Line> $lines */
    private function iban(array $lines): ?string
    {
        foreach ($lines as $line) {
            $index = $this->labelEnd($line['words'], 'IBAN SZAM:');
            if ($index === null) {
                continue;
            }

            $iban = '';
            $previous = null;
            foreach (array_slice($line['words'], $index) as $word) {
                if (! preg_match('/^[A-Za-z0-9]+$/', $word->text) || ($previous !== null && $word->x - $previous->xMax > self::WORD_GAP)) {
                    break;
                }
                $iban .= $word->text;
                $previous = $word;
            }

            $iban = strtoupper($iban);

            return preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban) ? $iban : null;
        }

        return null;
    }

    /**
     * @param  list<Line>  $lines
     * @return array{0: string, 1: string}|null
     */
    private function period(array $lines): ?array
    {
        $value = $this->textAfter($lines, 'IDOSZAK:');

        if ($value === null || ! preg_match('/(\d{4})\.(\d{2})\.(\d{2})\.?\s*[-–]\s*(\d{4})\.(\d{2})\.(\d{2})\.?/u', $value, $m)) {
            return null;
        }

        return ["$m[1]-$m[2]-$m[3]", "$m[4]-$m[5]-$m[6]"];
    }

    /**
     * The first word after the first occurrence of the label.
     *
     * @param  list<Line>  $lines
     */
    private function valueAfter(array $lines, string $label): ?string
    {
        foreach ($lines as $line) {
            $index = $this->labelEnd($line['words'], $label);
            if ($index !== null) {
                return $line['words'][$index]->text ?? null;
            }
        }

        return null;
    }

    /**
     * The words after the first occurrence of the label, joined.
     *
     * @param  list<Line>  $lines
     */
    private function textAfter(array $lines, string $label): ?string
    {
        foreach ($lines as $line) {
            $index = $this->labelEnd($line['words'], $label);
            if ($index !== null) {
                return $this->join(array_slice($line['words'], $index));
            }
        }

        return null;
    }

    /**
     * The first amount after the first occurrence of the label.
     *
     * @param  list<Line>  $lines
     */
    private function amountAfter(array $lines, string $label): ?int
    {
        foreach ($lines as $line) {
            $index = $this->labelEnd($line['words'], $label);
            if ($index !== null) {
                return $this->amounts(array_slice($line['words'], $index))[0]['minor'] ?? null;
            }
        }

        return null;
    }

    /**
     * The index of the word after the label when the line contains the label (compared folded), else null.
     *
     * @param  list<PdfWord>  $words
     */
    private function labelEnd(array $words, string $label): ?int
    {
        $length = substr_count($label, ' ') + 1;

        for ($start = 0; $start + $length <= count($words); $start++) {
            if (TextFold::fold($this->join(array_slice($words, $start, $length))) === $label) {
                return $start + $length;
            }
        }

        return null;
    }

    /**
     * The amount tokens of the words; a standalone minus sign just before a number makes it negative.
     *
     * @param  list<PdfWord>  $words
     * @return list<Amount>
     */
    private function amounts(array $words): array
    {
        $amounts = [];

        foreach ($words as $index => $word) {
            if (! preg_match('/^-?\d{1,3}(\.\d{3})*,\d{2}$/', $word->text)) {
                continue;
            }

            $minor = (int) str_replace(['.', ','], '', $word->text);
            $previous = $words[$index - 1] ?? null;

            if ($previous !== null && $previous->text === '-' && $minor > 0 && $word->x - $previous->xMax <= self::WORD_GAP) {
                $amounts[] = ['x' => $previous->x, 'xMax' => $word->xMax, 'minor' => -$minor, 'indexes' => [$index - 1, $index]];
            } else {
                $amounts[] = ['x' => $word->x, 'xMax' => $word->xMax, 'minor' => $minor, 'indexes' => [$index]];
            }
        }

        return $amounts;
    }

    /** @param Line $line */
    private function startsWithDate(array $line): bool
    {
        $first = $line['words'][0];

        return $first->x < self::DATE_MAX_X && preg_match('/^\d{4}\.\d{2}\.\d{2}\.$/', $first->text) === 1;
    }

    /** `2026.07.13.` → `2026-07-13`. */
    private function date(string $text): string
    {
        return str_replace('.', '-', substr($text, 0, 10));
    }

    /** @param list<PdfWord> $words */
    private function join(array $words): string
    {
        return implode(' ', array_map(fn (PdfWord $word) => $word->text, $words));
    }
}
