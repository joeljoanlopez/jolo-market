<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading;

use App\Receipts\Application\ReadReceipt\ReadReceiptData;
use App\Receipts\Application\ReadReceipt\ReceiptReader;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Receipts\Infrastructure\Reading\Ai\ReceiptAi;
use App\Receipts\Infrastructure\Reading\Ocr\ReceiptOcr;
use App\Receipts\Infrastructure\Reading\Parser\ReceiptTextParser;
use Psr\Log\LoggerInterface;

/**
 * Reads with the AI first and the OCR of the receipt's chain as fallback (PD-112). An AI answer
 * that does not add up gives way to an OCR reading that does (PD-153). Who read it is logged,
 * never the receipt text (PD-114).
 */
final readonly class AiThenOcrReceiptReader implements ReceiptReader
{
    /**
     * @param array<string, ReceiptTextParser> $parsers by supermarket id
     */
    public function __construct(
        private ReceiptAi $ai,
        private ReceiptOcr $ocr,
        private array $parsers,
        private LoggerInterface $logger,
    ) {
    }

    public function read(string $photo, PhotoType $photoType, SupermarketId $supermarketId): ?ReadReceiptData
    {
        $byAi = $this->ai->isConfigured() ? $this->ai->read($photo, $supermarketId) : null;
        if (null !== $byAi && $byAi->addsUp()) {
            return $this->logged($byAi, $supermarketId);
        }

        $byOcr = $this->readByOcr($photo, $supermarketId);
        if (null === $byAi) {
            return $this->logged($byOcr, $supermarketId);
        }

        return $this->logged(null !== $byOcr && $byOcr->addsUp() ? $byOcr : $byAi, $supermarketId);
    }

    private function readByOcr(string $photo, SupermarketId $supermarketId): ?ReadReceiptData
    {
        $parser = $this->parsers[$supermarketId->value()] ?? null;
        $text = null === $parser ? null : $this->ocr->text($photo);
        if (null === $parser || null === $text) {
            return null;
        }
        $data = $parser->parse($text);

        return null === $data->date && null === $data->totalCents && [] === $data->lines ? null : $data;
    }

    private function logged(?ReadReceiptData $data, SupermarketId $supermarketId): ?ReadReceiptData
    {
        $this->logger->info('Receipt read.', [
            'readBy' => null === $data ? 'none' : $data->readBy->value,
            'supermarket' => $supermarketId->value(),
            'addsUp' => null !== $data && $data->addsUp(),
            'aiConfigured' => $this->ai->isConfigured(),
        ]);

        return $data;
    }
}
