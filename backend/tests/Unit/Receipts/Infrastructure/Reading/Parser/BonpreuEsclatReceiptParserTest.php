<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Infrastructure\Reading\Parser\BonpreuEsclatReceiptParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BonpreuEsclatReceiptParserTest extends TestCase
{
    use ParsedLines;

    #[Test]
    public function it_reads_the_date_the_total_and_the_readable_lines_of_the_recorded_receipt(): void
    {
        $data = (new BonpreuEsclatReceiptParser())->parse(self::recordedText('bonpreu'));

        self::assertSame(ReadBy::OCR, $data->readBy);
        self::assertSame('2026-11-27', $data->date);
        self::assertSame(6494, $data->totalCents);
        // "PAPER DIN A4 ABACUS S.95" and "IOGURT OIROS GREC MA 2.993" are garbled, so they are left out.
        self::assertSame([
            ['product', 'PATATES RUFFLES PERN', 'units', 1, 299],
            ['product', 'GUANCIALE FERRARINI', 'units', 1, 249],
            ['product', 'FORMATGE BONPREU CHE', 'units', 1, 200],
            ['product', 'QUEFIR KAIKU NATURAL', 'units', 1, 199],
            ['product', 'SNACRS RISI CRISP. F', 'units', 1, 140],
            ['product', 'PATATES BONPREU GOUR', 'units', 1, 135],
            ['product', 'POLLASTRE SERRANO TO', 'units', 1, 223],
            ['product', 'POLLASTRE FORN SERRA', 'units', 1, 229],
            ['product', 'OFE FRODUC. VEGETAL SO', 'units', 1, 269],
            ['product', 'BARRETA CRISTALLINO', 'units', 1, 169],
            ['product', 'SNACRS BESTIAL COTNE', 'units', 1, 185],
            ['product', 'TASSA KASA GAT VERDA', 'units', 1, 299],
            ['product', 'MATO CADI', 'units', 1, 227],
            ['product', 'OUS SOLTES BONFREU G', 'units', 1, 305],
            ['product', 'ARROS AMB LLET GERVA', 'units', 1, 89],
            ['product', 'REFRESC FANTA GERDS', 'units', 1, 130],
            ['product', 'PREPARAT BONPREU CRE', 'units', 1, 185],
            ['product', 'OFE PERNIL CUIT BONPRE', 'units', 2, 490],
            ['discount', 'S0$ PERNIL CUIT', null, null, 123],
            ['product', 'PREPARAT ROYAL TORTI', 'units', 1, 145],
            ['product', 'PA DE MOTLLE KETTERE', 'units', 1, 299],
            ['product', 'FARINA BONPREU DE BL', 'units', 1, 72],
            ['product', 'SUCRE SUCREBO BLANC', 'units', 1, 90],
            ['product', 'SUCRE SUCREBO MORE', 'units', 1, 190],
            ['product', 'ESPINACS FINDUS PANS', 'units', 1, 399],
            ['product', 'GYOZA COCINARTE TOLL', 'units', 1, 185],
            ['product', 'SALTAT VERDURES BONP', 'units', 1, 116],
            ['product', 'SALTAT GRAELLA CN RU', 'units', 1, 193],
        ], self::lines($data));
    }

    #[Test]
    public function a_quantity_line_belongs_to_the_product_line_above_it(): void
    {
        $data = (new BonpreuEsclatReceiptParser())->parse("OFE PERNIL CUIT BONPRE 4.90\n2 unitats x 2.45\nTOTAL 4.90\n");

        self::assertSame([['product', 'OFE PERNIL CUIT BONPRE', 'units', 2, 490]], self::lines($data));
    }

    #[Test]
    public function a_discount_line_keeps_its_printed_text_and_a_positive_amount(): void
    {
        $data = (new BonpreuEsclatReceiptParser())->parse("OFE PERNIL CUIT BONPRE 4.90\n- 50% PERNIL CUIT -1.23\nTOTAL 3.67\n");

        self::assertSame(['discount', '50% PERNIL CUIT', null, null, 123], self::lines($data)[1]);
    }

    #[Test]
    public function the_lines_after_the_total_are_not_read_as_lines(): void
    {
        $data = (new BonpreuEsclatReceiptParser())->parse("MATO CADI 2.27\nTOTAL 2.27\nTARGETES 2.27\nCANVI 0.00\n");

        self::assertSame([['product', 'MATO CADI', 'units', 1, 227]], self::lines($data));
    }

    #[Test]
    public function a_text_without_a_receipt_reads_nothing(): void
    {
        $data = (new BonpreuEsclatReceiptParser())->parse("nothing useful\n");

        self::assertNull($data->date);
        self::assertNull($data->totalCents);
        self::assertSame([], $data->lines);
    }
}
