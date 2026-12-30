<?php

namespace Tests\Unit\Statements;

use App\Statements\Cib\CibItemMapper;
use App\Statements\Cib\CibStatementItem;
use PHPUnit\Framework\TestCase;

class CibItemMapperTest extends TestCase
{
    /** @param list<string> $lines */
    private function item(string $type, array $lines, int $amountMinor = -21600, string $reference = 'SM208247549'): CibStatementItem
    {
        return new CibStatementItem(1, '2026-07-13', '2026-07-14', $type, $reference, $amountMinor, null, $lines);
    }

    public function test_it_maps_an_outgoing_transfer(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('Kimenő azonnali utalás', [
            '11773016-12345678-00000000',
            'Minta Bolt Kft.',
            'Közlemény: rendelés 42',
            'Bank által megfizetett tranzakciós illeték: 3,00 HUF',
        ]));

        $this->assertSame('Minta Bolt Kft.', $data->counterpartyName);
        $this->assertNull($data->counterpartyIban);
        $this->assertSame('11773016-12345678-00000000 Minta Bolt Kft. rendelés 42', $data->description);
        $this->assertTrue($data->isDebit);
        $this->assertSame('HUF', $data->currency);
        $this->assertNull($data->transactionDate);
        $this->assertNull($data->merchantCategoryCode);
    }

    public function test_it_maps_a_credit_with_an_iban(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('Bejövő azonnali GIRO jóváírás', [
            'HU42 1177 3016 1111 2222 3333 4444',
            'Teszt Elek',
            'Közlemény: ajándék',
            'Végpontok közti azonosító: 123',
        ], 500000));

        $this->assertSame('Teszt Elek', $data->counterpartyName);
        $this->assertSame('HU42117730161111222233334444', $data->counterpartyIban);
        $this->assertSame('11773016-11112222-33334444 Teszt Elek ajándék', $data->description);
        $this->assertFalse($data->isDebit);
        $this->assertSame('5000.00', $data->amount);
    }

    public function test_it_continues_a_wrapped_notice(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('Kimenő azonnali utalás', [
            '11773016-12345678',
            'Minta Anna',
            'Közlemény: ebéd, mozi,',
            'kávé és sütemény',
            'Bank által megfizetett tranzakciós illeték: 3,00 HUF',
        ]));

        $this->assertSame('11773016-12345678 Minta Anna ebéd, mozi, kávé és sütemény', $data->description);
    }

    public function test_a_wrapped_information_sentence_does_not_continue_the_notice(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('Kimenő azonnali utalás', [
            '11773016-12345678',
            'Minta Anna',
            'Közlemény: ebéd',
            'Bank által megfizetett tranzakciós;',
            'illeték: 3,00 HUF',
            'Végpontok közti azonosító: 123',
        ]));

        $this->assertSame('11773016-12345678 Minta Anna ebéd', $data->description);
    }

    public function test_a_transfer_without_notice_or_name_does_not_crash(): void
    {
        $mapper = new CibItemMapper;

        $this->assertSame('11773016-12345678 Minta Anna', $mapper->toBankData($this->item('Kimenő utalás', ['11773016-12345678', 'Minta Anna']))->description);
        $this->assertSame('11773016-12345678', $mapper->toBankData($this->item('Kimenő utalás', ['11773016-12345678']))->description);
        $this->assertSame('', $mapper->toBankData($this->item('Kimenő utalás', []))->description);
    }

    public function test_it_maps_a_card_debit_and_masks_the_card_number(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('BANKKÁRTYA TERHELÉS', [
            '4000 1234 5678 9010 20260712 123456; 4590.00 HUF',
            '5411 348001HU PEKSEG; MINTAVAROS 12 0001234',
            'Bank által megfizetett tranzakciós; illeték: 13,77 HUF',
        ]));

        $this->assertNull($data->counterpartyName);
        $this->assertSame('4000 **** **** 9010 20260712 123456 4590.00 HUF 5411 348001HU PEKSEG MINTAVAROS 12 0001234', $data->description);
    }

    public function test_it_maps_a_fee_with_the_default_rule(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('Jutalék', [
            'MOBIL ÜZENET DÍJ (Kártyafigyelő DR); Küldött SMS, 3 Db',
            'ES8X46 +36 201234567 0E5; Bank által megfizetett tranzakciós',
            'illeték: 0,97 HUF;',
        ]));

        $this->assertNull($data->counterpartyName);
        $this->assertSame('MOBIL ÜZENET DÍJ (Kártyafigyelő DR) Küldött SMS, 3 Db ES8X46 +36 201234567 0E5', $data->description);
    }

    public function test_loan_and_interest_have_no_description(): void
    {
        $mapper = new CibItemMapper;

        $loan = $mapper->toBankData($this->item('HITEL TÖRLESZTÉS', ['Bank által megfizetett tranzakciós; illeték: 120,00 HUF']));
        $interest = $mapper->toBankData($this->item('Elszámolt kamat.', ['valami szöveg']));

        $this->assertSame('', $loan->description);
        $this->assertNull($loan->counterpartyName);
        $this->assertSame('', $interest->description);
        $this->assertNull($interest->counterpartyName);
    }

    public function test_it_builds_the_reference_and_amount(): void
    {
        $data = (new CibItemMapper)->toBankData($this->item('Jutalék', []));

        $this->assertSame('cib-pdf:2026-07-13:SM208247549:-21600', $data->entryReference);
        $this->assertSame('216.00', $data->amount);
        $this->assertSame('2026-07-13', $data->bookingDate);
        $this->assertSame('2026-07-14', $data->valueDate);
    }

    public function test_it_formats_small_and_large_amounts(): void
    {
        $mapper = new CibItemMapper;

        $this->assertSame('0.05', $mapper->toBankData($this->item('Jutalék', [], -5))->amount);
        $this->assertSame('12345.00', $mapper->toBankData($this->item('Jutalék', [], 1234500))->amount);
    }
}
