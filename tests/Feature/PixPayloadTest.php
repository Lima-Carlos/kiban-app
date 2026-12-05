<?php

namespace Tests\Feature;

use App\Support\Payments\Installments;
use App\Support\PixPayload;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * The static Pix "copy and paste" code (BR Code) made from the company's own key, and the split of a total into a
 * down payment and installments that always add up to the total in cents.
 */
class PixPayloadTest extends TestCase
{
    public function test_the_central_banks_example_comes_out_exactly(): void
    {
        // Example of the Central Bank of Brazil's manual (random key, no amount, txid "***").
        $this->assertSame(
            '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D',
            PixPayload::make('123e4567-e12b-12d1-a456-426655440000', 'Fulano de Tal', 'BRASILIA'),
        );
    }

    public function test_amount_reference_and_crc(): void
    {
        $payload = PixPayload::make('+5531999990000', 'Elétrica São João Ltda Muito Grande', 'Belo Horizonte MG', 123456, 'CX-12/P1');

        $this->assertStringContainsString('0014br.gov.bcb.pix0114+5531999990000', $payload);
        $this->assertStringContainsString('5407'.'1234.56', $payload);
        // No accents, cut to 25 and 15 characters.
        $this->assertStringContainsString('5925Eletrica Sao Joao Ltda Mu', $payload);
        $this->assertStringContainsString('6014Belo Horizonte', $payload);
        $this->assertStringContainsString('62100506CX12P1', $payload);
        // The last 4 characters are the CRC16 of everything before them.
        $this->assertSame(PixPayload::crc16(substr($payload, 0, -4)), substr($payload, -4));
        $this->assertSame('6304', substr($payload, -8, 4));
        $this->assertSame('29B1', PixPayload::crc16('123456789'));
    }

    public function test_keys_are_normalized_by_type(): void
    {
        $this->assertSame('12345678909', PixPayload::normalizeKey('cpf', '123.456.789-09'));
        $this->assertSame('11222333000181', PixPayload::normalizeKey('cnpj', '11.222.333/0001-81'));
        $this->assertSame('+5531999990000', PixPayload::normalizeKey('phone', '(31) 99999-0000'));
        $this->assertSame('+5531999990000', PixPayload::normalizeKey('phone', '+55 31 99999-0000'));
        $this->assertSame('pix@eletrica.com', PixPayload::normalizeKey('email', 'Pix@Eletrica.com'));
        $this->assertSame('123e4567-e12b-12d1-a456-426655440000', PixPayload::normalizeKey('random', '123E4567-E12B-12D1-A456-426655440000'));
        $this->assertNull(PixPayload::normalizeKey('cpf', '123'));
        $this->assertNull(PixPayload::normalizeKey('email', 'not an e-mail'));
        $this->assertNull(PixPayload::normalizeKey('random', 'abc'));
    }

    public function test_installments_add_up_to_the_total_and_the_last_takes_the_rounding(): void
    {
        $start = CarbonImmutable::parse('2026-01-31');

        $three = Installments::split(10000, 0, 3, $start);
        $this->assertSame([3333, 3333, 3334], array_column($three, 'amount_cents'));
        // Monthly keeps the day or the month's last day.
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], array_map(fn (array $line): string => $line['due_on']->toDateString(), $three));

        // Down payment today, the rest every 15 days after it.
        $down = Installments::split(100000, Installments::percentOf(100000, 30), 2, $start, null, 'biweekly');
        $this->assertSame([[0, 30000, '2026-01-31'], [1, 35000, '2026-02-15'], [2, 35000, '2026-03-02']], array_map(fn (array $line): array => [$line['number'], $line['amount_cents'], $line['due_on']->toDateString()], $down));

        // The down payment is the whole total: nothing else.
        $this->assertCount(1, Installments::split(5000, 9000, 3, $start));
        $this->assertSame(10001, array_sum(array_column(Installments::split(10001, 1, 7, $start), 'amount_cents')));
    }
}
