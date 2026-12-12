<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Messenger;

use App\Receipts\Application\ReadReceipt\ReadReceiptCommand;
use App\Receipts\Application\ReceiptReadingQueue;
use App\Receipts\Application\ReceiptReadingQueueUnavailable;
use App\Receipts\Domain\ValueObject\ReceiptId;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues the reading on the receipts transport (config/packages/messenger.yaml); the worker runs it.
 * A transport that cannot take it is unavailable (PD-236).
 */
final readonly class MessengerReceiptReadingQueue implements ReceiptReadingQueue
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function requestReading(ReceiptId $receiptId): void
    {
        try {
            $this->bus->dispatch(new ReadReceiptCommand($receiptId->value()));
        } catch (ExceptionInterface $exception) {
            throw ReceiptReadingQueueUnavailable::because($exception::class);
        }
    }
}
