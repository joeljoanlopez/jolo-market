<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\ReadBy;

/**
 * Mercadona prints "<units> <TEXT> [<unit price>] <amount>" with a decimal comma, "TOTAL (€)
 * <amount>" and the date as "DD/MM/YYYY HH:MM" under the address (E10.1).
 */
final readonly class MercadonaReceiptParser implements ReceiptTextParser
{
    /** The last amount of the line, with nothing but OCR noise after it. */
    private const string LAST_AMOUNT = '/^(.*)(?<![\d,-])(\d{1,4}),(\d{2})[^\p{L}\d]*$/u';
    private const string LINE_START = '/^(?:\S\s+)?(\d{1,3})\s+(.+)$/u';

    public function parse(string $text): ReadReceiptData
    {
        $lines = [];
        foreach (PrintedText::lines($text) as $line) {
            if (1 === preg_match('/\bTOTAL\b/u', $line)) {
                break;
            }
            $read = self::productLine($line);
            if (null !== $read) {
                $lines[] = $read;
            }
        }

        return new ReadReceiptData(ReadBy::OCR, self::date($text), self::total($text), $lines);
    }

    private static function productLine(string $line): ?ReadLineData
    {
        if (1 !== preg_match(self::LAST_AMOUNT, $line, $amount) || 1 !== preg_match(self::LINE_START, $amount[1], $start)) {
            return null;
        }
        $text = PrintedText::text($start[2]);
        if (null === $text) {
            return null;
        }

        return new ReadLineData('product', $text, 'units', (int) $start[1], PrintedText::cents($amount[2], $amount[3]));
    }

    private static function date(string $text): ?string
    {
        return 1 === preg_match('/\b(\d{2})\/(\d{2})\/(\d{4})\s+\d{2}:\d{2}/u', $text, $date) ? PrintedText::date($date[1], $date[2], $date[3]) : null;
    }

    private static function total(string $text): ?int
    {
        return 1 === preg_match('/\bTOTAL\s*\(€\)\s*(\d{1,4}),(\d{2})(?!\d)/u', $text, $total) ? PrintedText::cents($total[1], $total[2]) : null;
    }
}
