<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Reading;

use App\Receipts\Infrastructure\Reading\Ocr\TesseractReceiptOcr;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real ImageMagick and Tesseract of the php image on the recorded receipts (E10.17).
 */
final class TesseractReceiptOcrTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/Receipts/';

    #[Test]
    public function it_reads_the_text_of_a_digital_ticket(): void
    {
        $text = (new TesseractReceiptOcr())->text((string) file_get_contents(self::FIXTURES.'bonpreu.png'));

        self::assertNotNull($text);
        self::assertStringContainsString('PAPER DIN A4 ABACUS', $text);
        self::assertStringContainsString('Data: 27-11-26', $text);
    }

    #[Test]
    public function it_reads_the_text_of_a_photo(): void
    {
        $text = (new TesseractReceiptOcr())->text((string) file_get_contents(self::FIXTURES.'mercadona.jpg'));

        self::assertNotNull($text);
        self::assertStringContainsString('09/11/2026 18:47', $text);
        self::assertStringContainsString('LLET SENCERA S/LACT', $text);
    }

    #[Test]
    public function a_file_that_is_not_an_image_gives_no_text(): void
    {
        self::assertNull((new TesseractReceiptOcr())->text('not an image'));
    }
}
