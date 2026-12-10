<?php

declare(strict_types=1);

namespace App\Tests\Functional\Receipts\Infrastructure\Api;

use App\Receipts\Domain\ValueObject\ReceiptStatus;
use PHPUnit\Framework\Attributes\Test;

final class UploadReceiptApiTest extends ReceiptsApiTestCase
{
    #[Test]
    public function any_user_uploads_a_photo_of_their_own_and_gets_the_receipt_id_at_once(): void
    {
        $this->actAs('pedro');

        $this->uploadPhoto(listId: null);

        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        self::assertIsString($id);
        $receipt = $this->storedReceipt($id) ?? self::fail('The receipt is not stored.');
        self::assertSame(ReceiptStatus::READING, $receipt->status());
        self::assertSame($this->pedro, $receipt->ownerId()->value());
        self::assertSame([], $this->linkedListsOf($id));
        self::assertSame(self::JPEG, $this->storedPhoto($id));
    }

    #[Test]
    public function a_member_uploads_a_photo_linked_to_a_list_of_theirs(): void
    {
        $this->actAs('joan');

        $this->uploadPhoto();

        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame($this->joan, $this->storedReceipt($id)?->ownerId()->value());
        self::assertSame([self::LIST], $this->linkedListsOf($id));
    }

    #[Test]
    public function the_list_url_of_e10_still_uploads_a_receipt_linked_to_that_list(): void
    {
        $this->actAs('joan');

        $this->uploadPhoto(legacyList: self::LIST);

        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame([self::LIST], $this->linkedListsOf($id));
    }

    #[Test]
    public function the_worker_turns_it_into_an_empty_draft_while_no_reader_exists(): void
    {
        $this->actAs('maria');

        $id = $this->uploadedDraft();

        self::assertSame(ReceiptStatus::DRAFT, $this->storedReceipt($id)?->status());
    }

    #[Test]
    public function uploading_to_a_list_the_user_is_not_in_gets_404_and_stores_nothing(): void
    {
        $this->actAs('pedro');

        $this->uploadPhoto();
        $this->assertProblem(404);
        $this->uploadPhoto(legacyList: self::LIST);
        $this->assertProblem(404);
        $this->uploadPhoto(listId: self::UNKNOWN);
        $this->assertProblem(404);

        $this->actAs('maria');
        $this->send('GET', '/api/receipts');
        self::assertSame(['pending' => [], 'confirmed' => []], $this->json());
    }

    #[Test]
    public function a_file_that_is_not_jpeg_png_or_webp_gets_422_whatever_its_name(): void
    {
        $this->actAs('maria');

        $this->uploadPhoto('%PDF-1.7', fileName: 'ticket.jpg');

        $this->assertProblem(422);
    }

    #[Test]
    public function a_photo_over_10_mb_gets_422(): void
    {
        $this->actAs('maria');

        $this->uploadPhoto(self::JPEG.str_repeat('x', 10 * 1024 * 1024));

        $this->assertProblem(422);
    }

    #[Test]
    public function a_supermarket_that_is_not_enabled_gets_422(): void
    {
        $this->actAs('maria');

        $this->uploadPhoto(supermarketId: 'bonpreu');

        $this->assertProblem(422);
    }

    #[Test]
    public function a_missing_photo_or_supermarket_gets_422(): void
    {
        $this->actAs('maria');

        $this->client->request('POST', '/api/receipts', parameters: ['supermarketId' => 'mercadona'], server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->assertProblem(422);

        $this->uploadPhoto(supermarketId: '');
        $this->assertProblem(422);
    }

    #[Test]
    public function an_upload_without_the_csrf_header_gets_403(): void
    {
        $this->actAs('maria');

        $this->uploadPhoto(server: []);

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function an_anonymous_upload_gets_401(): void
    {
        $this->client->getCookieJar()->clear();

        $this->uploadPhoto();

        self::assertResponseStatusCodeSame(401);
    }
}
