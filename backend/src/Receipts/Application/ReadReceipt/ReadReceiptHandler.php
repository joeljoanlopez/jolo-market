<?php

declare(strict_types=1);

namespace App\Receipts\Application\ReadReceipt;

use App\Receipts\Application\LineLinker;
use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\ReadResult;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptLine;
use App\Receipts\Domain\Port\ReceiptChangedConcurrently;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\LineQuantity;
use App\Receipts\Domain\ValueObject\LineText;
use App\Receipts\Domain\ValueObject\QuantityUnit;
use App\Receipts\Domain\ValueObject\ReadBy;
use App\Receipts\Domain\ValueObject\ReceiptDate;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ReceiptLineId;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Exception\DomainError;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\Money;

/**
 * Run by the worker (PD-65): reads the photo and turns the receipt into a draft with what was
 * read, then links the lines the memory knows and suggests a product for the others (PD-67).
 * When reading fails the draft is empty, or, on a re-read, the previous draft stays (PD-237). A receipt deleted
 * meanwhile is skipped (PD-129); one changed otherwise gets the same reading on a fresh copy (PD-242).
 */
final readonly class ReadReceiptHandler
{
    public function __construct(
        private ReceiptRepository $receipts,
        private ReceiptPhotoStorage $photos,
        private ReceiptReader $reader,
        private LineLinker $linker,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    public function __invoke(ReadReceiptCommand $command): void
    {
        $id = ReceiptId::fromString($command->receiptId);
        $receipt = $this->receipts->findById($id);
        if (null === $receipt || ReceiptStatus::READING !== $receipt->status()) {
            return;
        }
        $result = $this->resultFor($receipt);

        for ($attempt = 1;; ++$attempt) {
            $this->apply($receipt, $result);
            try {
                $this->receipts->save($receipt);

                return;
            } catch (ReceiptChangedConcurrently $changed) {
                // PD-242: somebody joined, linked a list or regenerated the link meanwhile; the same reading
                // goes on a fresh copy, unless it was deleted (PD-129).
                $receipt = $this->receipts->findById($id);
                if (null === $receipt || ReceiptStatus::READING !== $receipt->status()) {
                    return;
                }
                if ($attempt >= ReceiptUpdater::MAX_ATTEMPTS) {
                    throw $changed;
                }
            }
        }
    }

    /**
     * A receipt read before is being re-read (it keeps what it had while reading): when nothing is read, its
     * previous draft stays (PD-237). A first reading that reads nothing is an empty draft (PD-65).
     */
    private function apply(Receipt $receipt, ReadResult $result): void
    {
        if (ReadBy::NONE === $result->readBy && null !== $receipt->readBy()) {
            $receipt->rereadFailed();

            return;
        }

        // Fresh lines on every attempt: the linker changes them.
        $lines = array_map(static fn (ReceiptLine $line): ReceiptLine => clone $line, $result->lines);
        $receipt->completeReading(ReadBy::NONE === $result->readBy ? $result : ReadResult::read($result->readBy, $result->date, $result->total, $lines), $this->clock->now());
        foreach ($receipt->lines() as $line) {
            $this->linker->apply($receipt, $line->id());
        }
    }

    private function resultFor(Receipt $receipt): ReadResult
    {
        $photo = $this->photos->read($receipt->id());
        $data = null === $photo ? null : $this->reader->read($photo, $receipt->photoType(), $receipt->supermarketId());
        if (null === $data || ReadBy::NONE === $data->readBy) {
            return ReadResult::failed();
        }

        $lines = [];
        foreach ($data->lines as $lineData) {
            $line = $this->lineFrom($lineData);
            if (null !== $line && \count($lines) < Receipt::MAX_LINES) {
                $lines[] = $line;
            }
        }

        return ReadResult::read($data->readBy, self::dateFrom($data->date), self::positive($data->totalCents), $lines);
    }

    /**
     * Anything that breaks the receipt rules is left out rather than guessed (PD-62).
     */
    private function lineFrom(ReadLineData $data): ?ReceiptLine
    {
        $amount = self::positive($data->amountCents);
        if (null === $amount) {
            return null;
        }

        try {
            $id = ReceiptLineId::fromString($this->ids->generate()->value());
            $text = LineText::fromString($data->text);
            if ('discount' === $data->kind) {
                return ReceiptLine::discount($id, $text, $amount);
            }
            $unit = null === $data->unit ? null : QuantityUnit::tryFrom($data->unit);
            if (null === $unit || null === $data->quantity) {
                return null;
            }

            return ReceiptLine::product($id, $text, LineQuantity::of($unit, $data->quantity), $amount);
        } catch (DomainError) {
            return null;
        }
    }

    private static function dateFrom(?string $date): ?ReceiptDate
    {
        try {
            return null === $date ? null : ReceiptDate::fromString($date);
        } catch (DomainError) {
            return null;
        }
    }

    private static function positive(?int $cents): ?Money
    {
        return null === $cents || $cents <= 0 ? null : Money::eur($cents);
    }
}
