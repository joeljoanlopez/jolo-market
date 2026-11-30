<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\ReadBy;

/**
 * Aldi prints "<TEXT> <amount> € <tax code>", a quantity line "<n> x <unit price> €" above its
 * product line, "A PAGAR <amount> €", and the date as "DD/MM/YY HH:MM" in the card block and
 * "Data: DD/MM/YYYY" in the invoice block (E10.1).
 */
final readonly class AldiReceiptParser implements ReceiptTextParser
{
    private const string PRODUCT = '/^(.+?)\s+(?<![\d,-])(\d{1,4}),(\d{2})\s*€(?:\s+\S{1,2})?$/u';
    private const string QUANTITY = '/^(\d{1,3})\s*[xX]\s*\d{1,4},\d{2}\s*€?$/u';

    public function parse(string $text): ReadReceiptData
    {
        $lines = [];
        $quantity = 1;
        foreach (PrintedText::lines($text) as $line) {
            if (str_contains($line, 'A PAGAR')) {
                break;
            }
            if (1 === preg_match(self::QUANTITY, $line, $match)) {
                $quantity = (int) $match[1];
                continue;
            }
            if (1 !== preg_match(self::PRODUCT, $line, $match)) {
                continue;
            }
            $productText = PrintedText::text($match[1]);
            if (null !== $productText) {
                $lines[] = new ReadLineData('product', $productText, 'units', $quantity, PrintedText::cents($match[2], $match[3]));
            }
            $quantity = 1;
        }

        return new ReadReceiptData(ReadBy::OCR, self::date($text), self::total($text), $lines);
    }

    private static function date(string $text): ?string
    {
        if (1 === preg_match('/\b(\d{2})\/(\d{2})\/(\d{2}|\d{4})\s+\d{2}:\d{2}/u', $text, $date)
            || 1 === preg_match('/Data:\s*(\d{2})\/(\d{2})\/(\d{4})\b/u', $text, $date)) {
            return PrintedText::date($date[1], $date[2], $date[3]);
        }

        return null;
    }

    private static function total(string $text): ?int
    {
        return 1 === preg_match('/A PAGAR\s+(\d{1,4}),(\d{2})(?!\d)/u', $text, $total) ? PrintedText::cents($total[1], $total[2]) : null;
    }
}
