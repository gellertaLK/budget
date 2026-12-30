<?php

namespace App\Statements\Cib;

use App\Banking\BankTransactionData;
use App\Categorization\TextFold;

/** Turns a statement item into the shape the bank API delivers for the same account. */
final class CibItemMapper
{
    private const INFO_SENTENCE = '/\s*;?\s*Bank által megfizetett tranzakciós;?\s*illeték:\s*[\d.,]+\s*HUF;?/u';

    public function toBankData(CibStatementItem $item): BankTransactionData
    {
        $lines = $this->cleanLines($item->lines);
        $type = TextFold::fold($item->type);

        $name = null;
        $iban = null;

        if (str_contains($type, 'UTALAS') || str_contains($type, 'JOVAIRAS')) {
            [$description, $name, $iban] = $this->transfer($lines);
        } elseif (str_starts_with($type, 'BANKKARTYA')) {
            $description = $this->card($lines);
        } elseif (str_starts_with($type, 'HITEL') || str_starts_with($type, 'ELSZAMOLT')) {
            $description = '';
        } else {
            $description = $this->flatten($lines);
        }

        return new BankTransactionData(
            entryReference: "cib-pdf:{$item->bookedOn}:{$item->reference}:{$item->amountMinor}",
            amount: $this->amount($item->amountMinor),
            currency: 'HUF',
            isDebit: $item->amountMinor < 0,
            bookingDate: $item->bookedOn,
            valueDate: $item->valueDate,
            transactionDate: null,
            counterpartyName: $name,
            counterpartyIban: $iban,
            description: $description,
            merchantCategoryCode: null,
        );
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function cleanLines(array $lines): array
    {
        $text = preg_replace(self::INFO_SENTENCE, "\n", implode("\n", $lines)) ?? '';

        return array_values(array_filter(
            array_map('trim', explode("\n", $text)),
            fn (string $line): bool => $line !== '',
        ));
    }

    /**
     * @param  list<string>  $lines
     * @return array{string, ?string, ?string}
     */
    private function transfer(array $lines): array
    {
        $account = $lines[0] ?? '';
        $name = $lines[1] ?? '';
        $iban = null;

        if (preg_match('/^HU\d{2}( \d{4}){6}$/', $account) === 1) {
            $iban = str_replace(' ', '', $account);
            $domestic = substr($iban, 4);
            $account = substr($domestic, 0, 8).'-'.substr($domestic, 8, 8).'-'.substr($domestic, 16, 8);
        }

        $notice = '';
        $inNotice = false;
        foreach (array_slice($lines, 2) as $line) {
            $folded = TextFold::fold($line);
            if (str_starts_with($folded, 'KOZLEMENY:')) {
                $inNotice = true;
                $notice = trim(substr($line, (int) strpos($line, ':') + 1));

                continue;
            }
            if (! $inNotice) {
                continue;
            }
            if (str_starts_with($folded, 'BANK ALTAL') || str_starts_with($folded, 'VEGPONTOK KOZTI AZONOSITO')) {
                break;
            }
            $notice = trim($notice.' '.$line);
        }

        $description = implode(' ', array_filter([$account, $name, $notice], fn (string $part): bool => $part !== ''));

        return [$description, $name !== '' ? $name : null, $iban];
    }

    /** @param list<string> $lines */
    private function card(array $lines): string
    {
        $text = preg_replace('/\b(\d{4}) \d{4} \d{4} (\d{4})\b/', '$1 **** **** $2', $this->flatten($lines)) ?? '';

        return $text;
    }

    /** @param list<string> $lines */
    private function flatten(array $lines): string
    {
        $text = str_replace(';', '', implode(' ', $lines));

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function amount(int $minor): string
    {
        $abs = abs($minor);

        return sprintf('%d.%02d', intdiv($abs, 100), $abs % 100);
    }
}
