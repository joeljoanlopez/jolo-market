<?php

declare(strict_types=1);

namespace App\Tests\Functional\Receipts\Infrastructure\Api;

use App\Receipts\Application\ReadReceipt\ReadReceiptCommand;
use App\Receipts\Application\ReadReceipt\ReadReceiptHandler;
use App\Receipts\Domain\ValueObject\ReceiptStatus;
use App\Receipts\Infrastructure\Messenger\MessengerReceiptReadingQueue;
use App\Receipts\Infrastructure\Reading\Ai\ConfiguredReceiptAiAvailability;
use App\Tests\Support\Receipts\FixedReceiptAiAvailability;
use App\Tests\Support\Receipts\RecordingReceiptReadingQueue;
use PHPUnit\Framework\Attributes\Test;

/**
 * "Volver a leer" (E28.7, PD-234 to PD-238). The receipt AI is configured here unless a test says otherwise;
 * the reader of the test container always fails, so a re-read keeps the previous draft (PD-237).
 */
final class RereadReceiptApiTest extends ReceiptsApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The fakes put in the container stay for every request.
        $this->client->disableReboot();
    }

    #[Test]
    public function a_list_member_rereads_a_draft_which_keeps_its_draft_when_nothing_is_read(): void
    {
        $this->aiConfigured(true);
        $this->actAs('maria');
        $id = $this->uploadedDraft();
        $this->send('PATCH', '/api/receipts/'.$id, ['date' => '2026-11-14', 'totalCents' => 400]);
        $this->send('GET', '/api/receipts/'.$id);
        self::assertFalse($this->json()['lastRereadFailed']);
        $this->actAs('joan');

        $this->send('POST', '/api/receipts/'.$id.'/reread');

        self::assertResponseStatusCodeSame(202);
        self::assertSame(ReceiptStatus::READING, $this->storedReceipt($id)?->status());
        $this->runWorker();
        $this->send('GET', '/api/receipts/'.$id);
        $json = $this->json();
        self::assertSame('draft', $json['status']);
        self::assertSame('2026-11-14', $json['date']);
        self::assertSame(400, $json['totalCents']);
        self::assertTrue($json['lastRereadFailed']);
    }

    #[Test]
    public function the_session_says_whether_the_receipt_ai_is_configured(): void
    {
        $this->aiConfigured(true);
        $this->actAs('maria');

        $this->send('GET', '/api/auth/me');

        self::assertTrue($this->json()['receiptAiEnabled'] ?? null);
    }

    #[Test]
    public function a_stranger_or_an_unknown_receipt_gets_404(): void
    {
        $this->aiConfigured(true);
        $this->actAs('maria');
        $id = $this->uploadedDraft();
        $this->actAs('pedro');

        $this->send('POST', '/api/receipts/'.$id.'/reread');
        $this->assertProblem(404);
        $this->send('POST', '/api/receipts/0193ffff-0000-7000-8000-000000000099/reread');
        $this->assertProblem(404);
        self::assertSame(ReceiptStatus::DRAFT, $this->storedReceipt($id)?->status());
    }

    #[Test]
    public function without_the_receipt_ai_it_is_404(): void
    {
        $this->aiConfigured(false);
        $this->actAs('maria');
        $id = $this->uploadedDraft();

        $this->send('POST', '/api/receipts/'.$id.'/reread');

        $this->assertProblem(404);
    }

    #[Test]
    public function a_confirmed_receipt_or_one_being_read_is_409(): void
    {
        $this->aiConfigured(true);
        $this->actAs('maria');
        $confirmed = $this->uploadedDraft();
        $this->send('PATCH', '/api/receipts/'.$confirmed, ['date' => '2026-11-14', 'totalCents' => 400]);
        $this->send('POST', '/api/receipts/'.$confirmed.'/confirm');
        $this->uploadPhoto();
        $reading = $this->json()['id'];
        self::assertIsString($reading);

        $this->send('POST', '/api/receipts/'.$confirmed.'/reread');
        $this->assertProblem(409);
        $this->send('POST', '/api/receipts/'.$reading.'/reread');
        $this->assertProblem(409);
    }

    #[Test]
    public function a_reread_that_cannot_be_queued_is_502_and_the_draft_stays(): void
    {
        $this->aiConfigured(true);
        $queue = new RecordingReceiptReadingQueue();
        self::getContainer()->set(MessengerReceiptReadingQueue::class, $queue);
        $this->actAs('maria');
        $this->uploadPhoto();
        $id = $this->json()['id'];
        self::assertIsString($id);
        $reader = self::getContainer()->get(ReadReceiptHandler::class);
        self::assertInstanceOf(ReadReceiptHandler::class, $reader);
        $reader(new ReadReceiptCommand($id));
        $queue->failNext();

        $this->send('POST', '/api/receipts/'.$id.'/reread');

        $this->assertProblem(502);
        self::assertSame(ReceiptStatus::DRAFT, $this->storedReceipt($id)?->status());
    }

    private function aiConfigured(bool $configured): void
    {
        self::getContainer()->set(ConfiguredReceiptAiAvailability::class, new FixedReceiptAiAvailability($configured));
    }
}
