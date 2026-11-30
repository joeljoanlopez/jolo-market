<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;

trait ParsedLines
{
    /**
     * The text TesseractReceiptOcr gave for a fixture photo (E10.17).
     */
    private static function recordedText(string $receipt): string
    {
        return (string) file_get_contents(__DIR__.'/../../../../../Fixtures/Receipts/ocr/'.$receipt.'.txt');
    }

    /**
     * @return list<array{string, string, string|null, int|null, int}>
     */
    private static function lines(ReadReceiptData $data): array
    {
        return array_map(
            static fn (ReadLineData $line): array => [$line->kind, $line->text, $line->unit, $line->quantity, $line->amountCents],
            $data->lines,
        );
    }
}
