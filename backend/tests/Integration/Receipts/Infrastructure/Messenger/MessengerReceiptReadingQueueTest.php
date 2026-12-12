<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Messenger;

use App\Receipts\Application\ReadReceipt\ReadReceiptCommand;
use App\Receipts\Application\ReceiptReadingQueue;
use App\Receipts\Application\ReceiptReadingQueueUnavailable;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Infrastructure\Messenger\MessengerReceiptReadingQueue;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class MessengerReceiptReadingQueueTest extends KernelTestCase
{
    #[Test]
    public function asking_to_read_a_receipt_queues_it_for_the_worker(): void
    {
        self::bootKernel();
        $queue = self::getContainer()->get('test.receipts.reading_queue');
        self::assertInstanceOf(ReceiptReadingQueue::class, $queue);

        $queue->requestReading(ReceiptId::fromString('0193aaaa-0000-7000-8000-000000000001'));

        $transport = self::getContainer()->get('messenger.transport.receipts');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $sent = $transport->getSent();
        self::assertCount(1, $sent);
        self::assertEquals(new ReadReceiptCommand('0193aaaa-0000-7000-8000-000000000001'), $sent[0]->getMessage());
    }

    #[Test]
    public function a_transport_that_cannot_take_the_reading_is_unavailable(): void
    {
        $bus = new class implements MessageBusInterface {
            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw new TransportException('The transport is down.');
            }
        };

        $this->expectException(ReceiptReadingQueueUnavailable::class);

        (new MessengerReceiptReadingQueue($bus))->requestReading(ReceiptId::fromString('0193aaaa-0000-7000-8000-000000000001'));
    }
}
