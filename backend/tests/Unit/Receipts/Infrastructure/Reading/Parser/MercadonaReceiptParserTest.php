<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Infrastructure\Reading\Parser\MercadonaReceiptParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MercadonaReceiptParserTest extends TestCase
{
    use ParsedLines;

    #[Test]
    public function it_reads_the_date_and_the_readable_lines_of_the_recorded_receipt(): void
    {
        $data = (new MercadonaReceiptParser())->parse(self::recordedText('mercadona'));

        self::assertSame(ReadBy::OCR, $data->readBy);
        self::assertSame('2026-11-09', $data->date);
        self::assertSame([
            ['product', 'POLLASTRE CERT E', 'units', 1, 878],
            ['product', 'ESPARREC VERD FI', 'units', 1, 300],
            ['product', 'FREGALL BLAU U', 'units', 1, 90],
            ['product', 'SUC 008 TARONJA', 'units', 1, 210],
            ['product', 'FORMATGE RATLLAT PIZ', 'units', 1, 160],
            ['product', 'CARAMEL EUCALIPTUS', 'units', 1, 100],
        ], self::lines($data));
    }

    #[Test]
    public function a_garbled_total_is_left_out_rather_than_guessed(): void
    {
        // The recorded text reads "TOTAL (€) 42,18" as "— A (€)\ 47,18".
        self::assertNull((new MercadonaReceiptParser())->parse(self::recordedText('mercadona'))->totalCents);
    }

    #[Test]
    public function it_reads_the_total(): void
    {
        $data = (new MercadonaReceiptParser())->parse("1 FILET 4,37\nTOTAL (€) 42,18\nTARGETA BANCARIA 42,18\n");

        self::assertSame(4218, $data->totalCents);
    }

    #[Test]
    public function a_line_of_several_units_takes_its_amount_after_the_unit_price(): void
    {
        $data = (new MercadonaReceiptParser())->parse("Descripció P. Unit Imp.(€)\n3 LLET SENCERA 1,03 3,09\nTOTAL (€) 3,09\n");

        self::assertSame([['product', 'LLET SENCERA', 'units', 3, 309]], self::lines($data));
    }

    #[Test]
    public function the_tax_summary_after_the_total_is_not_read_as_lines(): void
    {
        $data = (new MercadonaReceiptParser())->parse("1 FILET 4,37\nTOTAL (€) 4,37\nIVA BASE IMPOSABLE (€) QUOTA (€)\n10% 3,97 0,40\n");

        self::assertSame([['product', 'FILET', 'units', 1, 437]], self::lines($data));
    }

    #[Test]
    public function a_text_without_a_receipt_reads_nothing(): void
    {
        $data = (new MercadonaReceiptParser())->parse("nothing useful\n");

        self::assertNull($data->date);
        self::assertNull($data->totalCents);
        self::assertSame([], $data->lines);
    }
}
