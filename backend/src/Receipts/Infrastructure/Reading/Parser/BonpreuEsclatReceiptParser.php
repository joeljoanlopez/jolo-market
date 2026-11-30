<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Parser;

use App\Receipts\Application\ReadReceipt\ReadLineData;
use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Domain\ValueObject\ReadBy;

/**
 * Bonpreu i Esclat print "<TEXT> <amount>" with a decimal point, a quantity line "<n> unitats x
 * <unit price>" below its product line, discounts as "- <TEXT> -<amount>", "TOTAL <amount>" and
 * the date as "Data: DD-MM-YY" (E10.1).
 */
final readonly class BonpreuEsclatReceiptParser implements ReceiptTextParser
{
    private const string PRODUCT = '/^(.+?)\s+(?<![\d.-])(\d{1,4})\.(\d{2})$/u';
    private const string DISCOUNT = '/^-\s*(.+?)\s+-(\d{1,4})\.(\d{2})$/u';
    private const string QUANTITY = '/^(\d{1,3})\s+unitats?\s*[xX]\s*\d{1,4}\.\d{2}$/iu';

    public function parse(string $text): ReadReceiptData
    {
        $lines = [];
        $previousProduct = null;
        foreach (PrintedText::lines($text) as $line) {
            if (str_starts_with($line, 'TOTAL')) {
                break;
            }
            if (1 === preg_match(self::QUANTITY, $line, $match)) {
                if (null !== $previousProduct) {
                    array_pop($lines);
                    $lines[] = new ReadLineData('product', $previousProduct->text, 'units', (int) $match[1], $previousProduct->amountCents);
                }
                $previousProduct = null;
                continue;
            }
            $read = self::discountLine($line) ?? self::productLine($line);
            $previousProduct = 'product' === $read?->kind ? $read : null;
            if (null !== $read) {
                $lines[] = $read;
            }
        }

        return new ReadReceiptData(ReadBy::OCR, self::date($text), self::total($text), $lines);
    }

    private static function discountLine(string $line): ?ReadLineData
    {
        if (1 !== preg_match(self::DISCOUNT, $line, $match)) {
            return null;
        }

        return new ReadLineData('discount', mb_substr($match[1], 0, 120), null, null, PrintedText::cents($match[2], $match[3]));
    }

    private static function productLine(string $line): ?ReadLineData
    {
        if (1 !== preg_match(self::PRODUCT, $line, $match)) {
            return null;
        }
        $text = PrintedText::text($match[1]);

        return null === $text ? null : new ReadLineData('product', $text, 'units', 1, PrintedText::cents($match[2], $match[3]));
    }

    private static function date(string $text): ?string
    {
        return 1 === preg_match('/Data:\s*(\d{2})-(\d{2})-(\d{2})\b/u', $text, $date) ? PrintedText::date($date[1], $date[2], $date[3]) : null;
    }

    private static function total(string $text): ?int
    {
        return 1 === preg_match('/^\s*TOTAL\s+(\d{1,4})\.(\d{2})\s*$/mu', $text, $total) ? PrintedText::cents($total[1], $total[2]) : null;
    }
}
