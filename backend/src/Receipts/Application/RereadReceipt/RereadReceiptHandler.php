<?php

declare(strict_types=1);

namespace App\Receipts\Application\RereadReceipt;

use App\Receipts\Application\ReceiptAiAvailability;
use App\Receipts\Application\ReceiptReadingQueue;
use App\Receipts\Application\ReceiptReadingQueueUnavailable;
use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Model\ReceiptNotRereadable;
use App\Receipts\Domain\Model\ReceiptStillReading;

/**
 * "Volver a leer" (PD-234 to PD-236): whoever can edit a draft has the worker read its photo again, with the AI
 * first and the OCR as fallback, as on upload. It needs the receipt AI. The receipt is saved as reading before the
 * worker is asked, so the worker always finds it so; when it cannot be queued, the draft goes back to what it was.
 */
final readonly class RereadReceiptHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptAiAvailability $ai,
        private ReceiptReadingQueue $queue,
    ) {
    }

    /**
     * @throws ReceiptNotFound                unknown, not visible to the actor, or no receipt AI
     * @throws ReceiptNotRereadable           confirmed
     * @throws ReceiptStillReading            already being read
     * @throws ReceiptReadingQueueUnavailable the worker could not be asked
     */
    public function __invoke(RereadReceiptCommand $command): void
    {
        if (!$this->ai->isConfigured()) {
            throw ReceiptNotFound::withId($command->receiptId);
        }

        [$receiptId, $lastRereadFailed] = $this->updater->update($command->actorId, $command->receiptId, static function (Receipt $receipt): array {
            $failed = $receipt->lastRereadFailed();
            $receipt->startRereading();

            return [$receipt->id(), $failed];
        });

        try {
            $this->queue->requestReading($receiptId);
        } catch (ReceiptReadingQueueUnavailable $exception) {
            $this->updater->updateLoaded(
                fn (): Receipt => $this->updater->find($command->receiptId),
                static fn (Receipt $reading) => $reading->rereadNotQueued($lastRereadFailed),
            );

            throw $exception;
        }
    }
}
