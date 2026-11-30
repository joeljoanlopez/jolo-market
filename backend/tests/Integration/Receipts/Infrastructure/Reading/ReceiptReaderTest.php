<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Reading;

use App\Receipts\Application\ReadReceipt\ReceiptReader;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\SupermarketId;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The reader the worker gets, end to end. The tests configure no AI (PD-113), so it is the OCR.
 */
final class ReceiptReaderTest extends KernelTestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/Receipts/';

    #[Test]
    public function the_worker_reads_a_receipt_with_the_ocr_of_its_chain_when_no_ai_is_configured(): void
    {
        $reader = self::getContainer()->get('test.receipts.reader');
        self::assertInstanceOf(ReceiptReader::class, $reader);

        $data = $reader->read((string) file_get_contents(self::FIXTURES.'bonpreu.png'), PhotoType::PNG, SupermarketId::fromString('bonpreu'));

        self::assertNotNull($data);
        self::assertSame(ReadBy::OCR, $data->readBy);
        self::assertSame('2026-11-27', $data->date);
        self::assertSame(6494, $data->totalCents);
    }

    #[Test]
    public function a_photo_nobody_can_read_is_a_failure(): void
    {
        $reader = self::getContainer()->get('test.receipts.reader');
        self::assertInstanceOf(ReceiptReader::class, $reader);

        self::assertNull($reader->read("\xFF\xD8\xFFnot really a photo", PhotoType::JPEG, SupermarketId::fromString('mercadona')));
    }
}
