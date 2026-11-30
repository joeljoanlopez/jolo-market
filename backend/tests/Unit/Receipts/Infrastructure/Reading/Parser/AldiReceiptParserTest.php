<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Infrastructure\Reading\Parser\AldiReceiptParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AldiReceiptParserTest extends TestCase
{
    use ParsedLines;

    #[Test]
    public function it_reads_the_date_the_total_and_the_readable_lines_of_the_recorded_receipt(): void
    {
        $data = (new AldiReceiptParser())->parse(self::recordedText('aldi'));

        self::assertSame(ReadBy::OCR, $data->readBy);
        self::assertSame('2026-11-23', $data->date);
        self::assertSame(1091, $data->totalCents);
        // "SUC TARONJA AMB POLPA 3,598" is garbled, so it is left out.
        self::assertSame([
            ['product', 'BOMBONES', 'units', 1, 289],
            ['product', 'BOMBONS NEW DELICE', 'units', 1, 319],
            ['product', 'CROISSANT DE CREMA CAC', 'units', 1, 65],
        ], self::lines($data));
    }

    #[Test]
    public function a_quantity_line_belongs_to_the_product_line_below_it(): void
    {
        $data = (new AldiReceiptParser())->parse("BOMBONES 70% CACAO 2,89 € 3\n2 x 1,79 €\nSUC TARONJA AMB POLPA 3,58 € 3\nA PAGAR 6,47 €\n");

        self::assertSame([
            ['product', 'BOMBONES 70% CACAO', 'units', 1, 289],
            ['product', 'SUC TARONJA AMB POLPA', 'units', 2, 358],
        ], self::lines($data));
    }

    #[Test]
    public function the_payment_block_after_the_total_is_not_read_as_lines(): void
    {
        $data = (new AldiReceiptParser())->parse("CROISSANT 0,65 € 3\nA PAGAR 0,65 €\nPagament amb targeta 0,65 €\n");

        self::assertSame([['product', 'CROISSANT', 'units', 1, 65]], self::lines($data));
    }

    #[Test]
    public function it_reads_the_invoice_date_when_the_card_block_has_none(): void
    {
        self::assertSame('2026-11-23', (new AldiReceiptParser())->parse("A PAGAR 1,00 €\nData: 23/11/2026 17:58:42\n")->date);
    }

    #[Test]
    public function a_text_without_a_receipt_reads_nothing(): void
    {
        $data = (new AldiReceiptParser())->parse("nothing useful\n");

        self::assertNull($data->date);
        self::assertNull($data->totalCents);
        self::assertSame([], $data->lines);
    }
}
