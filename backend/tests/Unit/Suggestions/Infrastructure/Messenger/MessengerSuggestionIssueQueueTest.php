<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Infrastructure\Messenger;

use App\Suggestions\Application\SuggestionIssueQueueUnavailable;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Infrastructure\Messenger\MessengerSuggestionIssueQueue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerSuggestionIssueQueueTest extends TestCase
{
    #[Test]
    public function a_queue_that_cannot_take_the_rewrite_is_unavailable(): void
    {
        $bus = new class implements MessageBusInterface {
            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw new TransportException('The database is gone.');
            }
        };

        $this->expectException(SuggestionIssueQueueUnavailable::class);

        (new MessengerSuggestionIssueQueue($bus))->requestRewrite(SuggestionId::fromString('0193dddd-0000-7000-8000-000000000001'));
    }
}
