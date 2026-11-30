<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Parser;

/**
 * What the chain parsers share to read OCR text without guessing (PD-62).
 */
final class PrintedText
{
    /**
     * A word as receipts print it: capitals, digits and a few signs. OCR noise (lowercase letters,
     * dashes, stray quotes) is not one.
     */
    private const string WORD = '/^[\p{Lu}0-9%+\/.&\'·ºª-]*[\p{Lu}0-9][\p{Lu}0-9%+\/.&\'·ºª-]*$/u';

    /**
     * The printed text of a line: its words up to the first piece of OCR noise.
     */
    public static function text(string $words): ?string
    {
        $text = [];
        foreach (preg_split('/\s+/', trim($words)) ?: [] as $word) {
            if (1 !== preg_match(self::WORD, $word)) {
                break;
            }
            $text[] = $word;
        }

        return [] === $text ? null : mb_substr(implode(' ', $text), 0, 120);
    }

    public static function cents(string $euros, string $cents): int
    {
        return (int) $euros * 100 + (int) $cents;
    }

    /**
     * "YYYY-MM-DD", or null when the printed day does not exist. A two-digit year means 20YY.
     */
    public static function date(string $day, string $month, string $year): ?string
    {
        $year = 2 === \strlen($year) ? 2000 + (int) $year : (int) $year;

        return checkdate((int) $month, (int) $day, $year) ? \sprintf('%04d-%02d-%02d', $year, (int) $month, (int) $day) : null;
    }

    /**
     * @return list<string>
     */
    public static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn (string $line): bool => '' !== $line));
    }
}
