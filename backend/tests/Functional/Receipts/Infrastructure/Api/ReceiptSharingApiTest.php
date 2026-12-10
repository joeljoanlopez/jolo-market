<?php

declare(strict_types=1);

namespace App\Tests\Functional\Receipts\Infrastructure\Api;

use PHPUnit\Framework\Attributes\Test;

/**
 * Following a receipt by its link, leaving it, linking it to lists and duplicating it (PD-182 to
 * PD-190). Owner-only actions by anyone else get a 404 (PD-15).
 */
final class ReceiptSharingApiTest extends ReceiptsApiTestCase
{
    #[Test]
    public function a_user_follows_a_receipt_by_its_link_and_sees_it_as_a_recipient(): void
    {
        $this->actAs('maria');
        $id = $this->uploadedDraft(listId: null);
        $this->actAs('pedro');

        $this->send('POST', '/api/receipts/join/'.$this->shareTokenOf($id));

        self::assertResponseIsSuccessful();
        self::assertSame(['id' => $id], $this->json());
        $this->send('GET', '/api/receipts/'.$id);
        self::assertResponseIsSuccessful();
        self::assertSame('recipient', $this->json()['role']);
        self::assertNull($this->json()['shareToken']);
    }

    #[Test]
    public function an_unknown_or_malformed_link_gets_404(): void
    {
        $this->actAs('pedro');

        $this->send('POST', '/api/receipts/join/unknown-receipt-token-00000000000');
        $this->assertProblem(404);
        $this->send('POST', '/api/receipts/join/x');
        $this->assertProblem(404);
    }

    #[Test]
    public function the_owner_regenerates_the_link_and_the_old_one_stops_working(): void
    {
        $this->actAs('maria');
        $id = $this->uploadedDraft(listId: null);
        $old = $this->shareTokenOf($id);

        $this->send('POST', '/api/receipts/'.$id.'/share-token');

        self::assertResponseIsSuccessful();
        $new = $this->json()['shareToken'];
        self::assertIsString($new);
        self::assertNotSame($old, $new);
        $this->actAs('pedro');
        $this->send('POST', '/api/receipts/join/'.$old);
        $this->assertProblem(404);
        $this->send('POST', '/api/receipts/join/'.$new);
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function a_recipient_leaves_a_receipt_and_stops_seeing_it(): void
    {
        $id = $this->receiptFollowedByPedro();

        $this->send('POST', '/api/receipts/'.$id.'/leave');

        self::assertResponseStatusCodeSame(204);
        $this->send('GET', '/api/receipts/'.$id);
        $this->assertProblem(404);
    }

    #[Test]
    public function the_owner_cannot_leave_their_receipt(): void
    {
        $this->actAs('maria');
        $id = $this->uploadedDraft(listId: null);

        $this->send('POST', '/api/receipts/'.$id.'/leave');

        $this->assertProblem(409);
    }

    #[Test]
    public function the_owner_removes_a_recipient(): void
    {
        $id = $this->receiptFollowedByPedro();
        $this->actAs('maria');

        $this->send('DELETE', '/api/receipts/'.$id.'/recipients/'.$this->pedro);

        self::assertResponseStatusCodeSame(204);
        $this->send('GET', '/api/receipts/'.$id);
        self::assertSame([], $this->json()['recipients']);
        $this->send('DELETE', '/api/receipts/'.$id.'/recipients/'.$this->pedro);
        $this->assertProblem(404);
    }

    #[Test]
    public function the_owner_links_a_receipt_to_a_list_of_theirs_and_unlinks_it(): void
    {
        $this->actAs('maria');
        $id = $this->uploadedDraft(listId: null);

        $this->send('PUT', '/api/receipts/'.$id.'/lists/'.self::LIST);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([self::LIST], $this->linkedListsOf($id));

        $this->send('DELETE', '/api/receipts/'.$id.'/lists/'.self::LIST);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->linkedListsOf($id));
    }

    #[Test]
    public function linking_to_a_list_the_owner_is_not_in_gets_404(): void
    {
        $this->storePedroList();
        $this->actAs('maria');
        $id = $this->uploadedDraft(listId: null);

        $this->send('PUT', '/api/receipts/'.$id.'/lists/'.self::PEDRO_LIST);
        $this->assertProblem(404);
        $this->send('PUT', '/api/receipts/'.$id.'/lists/'.self::UNKNOWN);
        $this->assertProblem(404);

        self::assertSame([], $this->linkedListsOf($id));
    }

    #[Test]
    public function a_list_member_or_recipient_duplicates_a_receipt_into_one_of_their_own(): void
    {
        $id = $this->receiptFollowedByPedro();

        $this->send('POST', '/api/receipts/'.$id.'/duplicate');

        self::assertResponseStatusCodeSame(201);
        $copy = $this->json()['id'];
        self::assertIsString($copy);
        self::assertNotSame($id, $copy);
        self::assertSame($this->pedro, $this->storedReceipt($copy)?->ownerId()->value());
        self::assertSame(self::JPEG, $this->storedPhoto($copy));
        $this->send('GET', '/api/receipts/'.$copy);
        self::assertSame('owner', $this->json()['role']);
    }

    #[Test]
    public function owner_only_actions_by_others_get_404_and_change_nothing(): void
    {
        $this->storePedroList();
        $id = $this->receiptFollowedByPedro();
        $token = $this->shareTokenOf($id);

        foreach (['pedro', 'joan'] as $other) {
            $this->actAs($other);
            $requests = [
                ['POST', '/api/receipts/'.$id.'/share-token'],
                ['DELETE', '/api/receipts/'.$id.'/recipients/'.$this->pedro],
                ['PUT', '/api/receipts/'.$id.'/lists/'.self::PEDRO_LIST],
                ['DELETE', '/api/receipts/'.$id.'/lists/'.self::LIST],
                ['DELETE', '/api/receipts/'.$id],
            ];
            foreach ($requests as [$method, $uri]) {
                $this->send($method, $uri);
                $this->assertProblem(404);
            }
        }

        self::assertSame($token, $this->shareTokenOf($id));
        self::assertSame([self::LIST], $this->linkedListsOf($id));
        self::assertCount(1, $this->storedReceipt($id)?->recipients() ?? []);
    }

    #[Test]
    public function strangers_get_404_for_leaving_and_duplicating(): void
    {
        $this->actAs('maria');
        $id = $this->uploadedDraft(listId: null);
        $this->actAs('pedro');

        foreach (['/leave', '/duplicate'] as $action) {
            $this->send('POST', '/api/receipts/'.$id.$action);
            $this->assertProblem(404);
        }
        $this->send('POST', '/api/receipts/'.self::UNKNOWN.'/duplicate');
        $this->assertProblem(404);
    }

    /**
     * Maria's draft, linked to her shared list, which Pedro follows by its link; acts as Pedro.
     */
    private function receiptFollowedByPedro(): string
    {
        $this->actAs('maria');
        $id = $this->uploadedDraft();
        $this->actAs('pedro');
        $this->send('POST', '/api/receipts/join/'.$this->shareTokenOf($id));
        self::assertResponseIsSuccessful();

        return $id;
    }
}
