<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Application;

use App\Receipts\Application\EditReceipt\AddLineCommand;
use App\Receipts\Application\EditReceipt\AddLineHandler;
use App\Receipts\Application\EditReceipt\LinkLineCommand;
use App\Receipts\Application\EditReceipt\LinkLineHandler;
use App\Receipts\Application\GetMyReceipts\GetMyReceiptsHandler;
use App\Receipts\Application\GetMyReceipts\GetMyReceiptsQuery;
use App\Receipts\Application\GetMyReceipts\MyReceiptsView;
use App\Receipts\Application\GetMyReceipts\ReceiptSummary;
use App\Receipts\Application\GetReceipt\GetReceiptHandler;
use App\Receipts\Application\GetReceipt\GetReceiptQuery;
use App\Receipts\Application\GetReceipt\ReceiptLineProductView;
use App\Receipts\Application\GetReceipt\ReceiptLineView;
use App\Receipts\Application\GetReceipt\ReceiptUserView;
use App\Receipts\Application\GetReceipt\ReceiptView;
use App\Receipts\Application\GetSpending\GetSpendingHandler;
use App\Receipts\Application\GetSpending\GetSpendingQuery;
use App\Receipts\Application\GetSpending\MonthlySpending;
use App\Receipts\Application\GetSpending\SupermarketSpending;
use App\Receipts\Application\ReceiptListNotFound;
use App\Receipts\Application\UserList;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Receipts\InMemoryReceiptProductCatalog;
use App\Tests\Support\Receipts\InMemorySpendingReadModel;
use App\Tests\Support\Receipts\SequentialShareTokenGenerator;
use PHPUnit\Framework\Attributes\Test;

final class ReceiptQueriesTest extends ReceiptHandlersTestCase
{
    #[Test]
    public function a_list_member_sees_the_receipt_with_its_lines_products_and_difference(): void
    {
        $receiptId = $this->draft();
        $this->updateReceipt(self::MARIA, $receiptId, '2026-11-14', 1000);
        $milk = $this->addLine($receiptId, 'product', 'LECHE ENT.', 'units', 6, 534);
        $bread = $this->addLine($receiptId, 'product', 'PAN MOLDE', 'kg', 250, 300);
        $this->link($receiptId, $bread, self::BREAD);
        $other = $this->addLine($receiptId, 'product', 'DETERGENTE', 'units', 1, 399);
        $discount = $this->addLine($receiptId, 'discount', 'DTO', null, null, 50);

        $view = $this->getReceipt(self::JOAN, $receiptId);

        self::assertSame($receiptId, $view->id);
        self::assertSame('draft', $view->status);
        self::assertSame('listMember', $view->role);
        self::assertSame('mercadona', $view->supermarketId);
        self::assertSame('Mercadona', $view->supermarketName);
        self::assertSame('2026-11-14', $view->date);
        self::assertSame(1000, $view->totalCents);
        self::assertEquals(new ReceiptUserView(self::MARIA, 'maria'), $view->owner);
        self::assertSame('2026-11-14T18:00:00+00:00', $view->uploadedAt);
        self::assertSame(534 + 300 + 399 - 50 - 1000, $view->differenceCents);
        self::assertEquals([
            new ReceiptLineView($milk, 'product', 'LECHE ENT.', 'units', 6, 534, null, new ReceiptLineProductView(self::MILK, 'Leche entera', 'Hacendado', true)),
            new ReceiptLineView($bread, 'product', 'PAN MOLDE', 'kg', 250, 300, new ReceiptLineProductView(self::BREAD, 'Pan de molde', 'Hacendado', false), null),
            new ReceiptLineView($other, 'product', 'DETERGENTE', 'units', 1, 399, null, null),
            new ReceiptLineView($discount, 'discount', 'DTO', null, null, 50, null, null),
        ], $view->lines);
    }

    #[Test]
    public function everyone_sees_whether_the_last_reread_read_nothing(): void
    {
        $receiptId = $this->draft();
        self::assertFalse($this->getReceipt(self::JOAN, $receiptId)->lastRereadFailed);
        $receipt = $this->receipt($receiptId);
        $receipt->startRereading();
        $this->receipts->save($receipt);
        $this->readByWorker($receiptId);

        self::assertTrue($this->getReceipt(self::JOAN, $receiptId)->lastRereadFailed);
        self::assertTrue($this->getReceipt(self::MARIA, $receiptId)->lastRereadFailed);
    }

    #[Test]
    public function only_the_owner_sees_the_link_the_recipients_and_the_linked_lists(): void
    {
        $receiptId = $this->draft();
        $this->join(self::PEDRO, $receiptId);

        $owner = $this->getReceipt(self::MARIA, $receiptId);
        $recipient = $this->getReceipt(self::PEDRO, $receiptId);
        $member = $this->getReceipt(self::JOAN, $receiptId);

        self::assertSame('owner', $owner->role);
        self::assertSame(SequentialShareTokenGenerator::nth(1), $owner->shareToken);
        self::assertEquals([new ReceiptUserView(self::PEDRO, 'pedro')], $owner->recipients);
        self::assertEquals([new UserList(self::LIST, 'Compra semanal')], $owner->linkedLists);
        foreach ([$recipient, $member] as $view) {
            self::assertNull($view->shareToken);
            self::assertSame([], $view->recipients);
            self::assertSame([], $view->linkedLists);
        }
        self::assertSame('recipient', $recipient->role);
        self::assertEquals(new ReceiptUserView(self::MARIA, 'maria'), $recipient->owner);
    }

    #[Test]
    public function a_recipient_who_is_also_a_list_member_is_a_recipient(): void
    {
        $receiptId = $this->draft();
        $this->join(self::JOAN, $receiptId);

        self::assertSame('recipient', $this->getReceipt(self::JOAN, $receiptId)->role);
    }

    #[Test]
    public function a_linked_product_the_catalog_no_longer_knows_is_shown_by_the_line_text(): void
    {
        $this->catalog->add('0191bbbb-0000-7000-8000-000000000008', 'mercadona', 'Pan viejo');
        $receiptId = $this->draft();
        $line = $this->addLine($receiptId, 'product', 'PAN VIEJO', 'units', 1, 100);
        $this->link($receiptId, $line, '0191bbbb-0000-7000-8000-000000000008');
        $this->catalog = new InMemoryReceiptProductCatalog();

        $view = $this->getReceipt(self::MARIA, $receiptId);

        self::assertEquals(new ReceiptLineProductView('0191bbbb-0000-7000-8000-000000000008', null, null, false), $view->lines[0]->linkedProduct);
        self::assertSame('PAN VIEJO', $view->lines[0]->text);
    }

    #[Test]
    public function a_receipt_being_read_has_no_date_total_or_difference(): void
    {
        $view = $this->getReceipt(self::MARIA, $this->upload());

        self::assertSame('reading', $view->status);
        self::assertNull($view->date);
        self::assertNull($view->totalCents);
        self::assertNull($view->differenceCents);
        self::assertSame([], $view->lines);
    }

    #[Test]
    public function someone_without_access_does_not_see_the_receipt_or_the_list(): void
    {
        $receiptId = $this->draft();

        self::expectExceptionIn(ReceiptNotFound::class, fn () => $this->getReceipt(self::PEDRO, $receiptId));
        self::expectExceptionIn(ReceiptListNotFound::class, fn () => $this->myReceipts(self::PEDRO, self::LIST));
        self::expectExceptionIn(ReceiptListNotFound::class, fn () => $this->spending(self::PEDRO, self::LIST));
        self::expectExceptionIn(ReceiptListNotFound::class, fn () => $this->myReceipts(self::MARIA, 'list-1'));
        self::expectExceptionIn(ReceiptListNotFound::class, fn () => $this->spending(self::MARIA, 'list-1'));
    }

    #[Test]
    public function my_receipts_show_pending_ones_apart_from_confirmed_ones_newest_first(): void
    {
        $older = $this->confirmed('2026-11-02', 1000);
        $this->clock->advance(new \DateInterval('PT1M'));
        $newer = $this->confirmed('2026-11-10', 2000, 'aldi');
        $this->clock->advance(new \DateInterval('PT1M'));
        $sameDayLaterUpload = $this->confirmed('2026-11-10', 500);
        $this->clock->advance(new \DateInterval('PT1M'));
        $draft = $this->draft();
        $this->clock->advance(new \DateInterval('PT1M'));
        $reading = $this->upload(self::JOAN);

        $view = $this->myReceipts(self::JOAN);

        self::assertSame([$reading, $draft], self::idsOf($view->pending));
        self::assertSame(['reading', 'draft'], array_map(static fn (ReceiptSummary $receipt): string => $receipt->status, $view->pending));
        self::assertSame([$sameDayLaterUpload, $newer, $older], self::idsOf($view->confirmed));
        self::assertEquals(
            new ReceiptSummary($newer, 'confirmed', 'aldi', 'Aldi', '2026-11-10', 2000, new ReceiptUserView(self::MARIA, 'maria'), '2026-11-14T18:01:00+00:00', [new UserList(self::LIST, 'Compra semanal')]),
            $view->confirmed[1],
        );
    }

    #[Test]
    public function my_receipts_mix_own_ones_shared_by_link_and_through_lists_each_once(): void
    {
        $own = $this->draft(self::PEDRO, listId: null);
        $this->clock->advance(new \DateInterval('PT1M'));
        $byLink = $this->draft(self::MARIA, listId: null);
        $this->join(self::PEDRO, $byLink);
        $this->clock->advance(new \DateInterval('PT1M'));
        $throughList = $this->draft(self::JOAN, listId: null);
        $this->linkToList(self::JOAN, $throughList, self::OTHER_LIST_OF_JOAN);
        $this->clock->advance(new \DateInterval('PT1M'));
        $byLinkAndList = $this->draft(self::JOAN, listId: null);
        $this->linkToList(self::JOAN, $byLinkAndList, self::OTHER_LIST_OF_JOAN);
        $this->join(self::PEDRO, $byLinkAndList);
        $this->draft(self::MARIA);

        $view = $this->myReceipts(self::PEDRO);

        self::assertSame([$byLinkAndList, $throughList, $byLink, $own], self::idsOf($view->pending));
        self::assertEquals(new ReceiptUserView(self::JOAN, 'joan'), $view->pending[1]->owner);
        self::assertEquals([new UserList(self::OTHER_LIST_OF_JOAN, 'Cena')], $view->pending[1]->lists);
        self::assertSame([], $view->pending[2]->lists);
    }

    #[Test]
    public function with_a_list_only_its_receipts_are_shown(): void
    {
        $linked = $this->draft(self::MARIA);
        $this->draft(self::MARIA, listId: null);
        $this->draft(self::PEDRO, listId: self::OTHER_LIST);

        self::assertSame([$linked], self::idsOf($this->myReceipts(self::JOAN, self::LIST)->pending));
        self::assertEquals(new MyReceiptsView([], []), $this->myReceipts(self::PEDRO, self::OTHER_LIST_OF_JOAN));
    }

    #[Test]
    public function spending_adds_up_confirmed_receipts_per_month_and_supermarket_newest_month_first(): void
    {
        $this->clock = FixedClock::at('2026-12-20 10:00:00');
        $this->confirmed('2026-11-02', 1000);
        $this->confirmed('2026-11-30', 250);
        $this->confirmed('2026-11-15', 2000, 'aldi');
        $this->confirmed('2026-12-01', 700);
        $draft = $this->draft();
        $this->updateReceipt(self::MARIA, $draft, '2026-12-02', 9999);
        $this->upload();

        $expected = [
            new MonthlySpending('2026-12', 700, [new SupermarketSpending('mercadona', 'Mercadona', 700)]),
            new MonthlySpending('2026-11', 3250, [
                new SupermarketSpending('aldi', 'Aldi', 2000),
                new SupermarketSpending('mercadona', 'Mercadona', 1250),
            ]),
        ];
        self::assertEquals($expected, $this->spending(self::MARIA));
        self::assertEquals($expected, $this->spending(self::JOAN, self::LIST));
    }

    #[Test]
    public function a_receipt_linked_to_two_lists_counts_once_personally_and_once_in_each_list(): void
    {
        $this->lists->join(self::OTHER_LIST, self::MARIA);
        $receiptId = $this->confirmed('2026-11-02', 1000);
        $this->linkToList(self::MARIA, $receiptId, self::OTHER_LIST);
        $this->join(self::JOAN, $receiptId);

        $once = [new MonthlySpending('2026-11', 1000, [new SupermarketSpending('mercadona', 'Mercadona', 1000)])];
        self::assertEquals($once, $this->spending(self::MARIA));
        self::assertEquals($once, $this->spending(self::JOAN));
        self::assertEquals($once, $this->spending(self::MARIA, self::LIST));
        self::assertEquals($once, $this->spending(self::MARIA, self::OTHER_LIST));
    }

    #[Test]
    public function a_shared_receipt_the_user_duplicated_counts_once(): void
    {
        $receiptId = $this->confirmed('2026-11-02', 1000);
        $this->duplicate(self::JOAN, $receiptId);

        $once = [new MonthlySpending('2026-11', 1000, [new SupermarketSpending('mercadona', 'Mercadona', 1000)])];
        self::assertEquals($once, $this->spending(self::JOAN));
        self::assertEquals($once, $this->spending(self::MARIA));
        self::assertEquals($once, $this->spending(self::MARIA, self::LIST));
    }

    #[Test]
    public function without_confirmed_receipts_there_is_no_spending(): void
    {
        $this->draft();

        self::assertSame([], $this->spending(self::MARIA));
        self::assertSame([], $this->spending(self::MARIA, self::LIST));
    }

    /**
     * @param list<ReceiptSummary> $summaries
     *
     * @return list<string>
     */
    private static function idsOf(array $summaries): array
    {
        return array_map(static fn (ReceiptSummary $receipt): string => $receipt->id, $summaries);
    }

    private function addLine(string $receiptId, string $kind, string $text, ?string $unit, ?int $quantity, int $amountCents): string
    {
        return (new AddLineHandler($this->updater(), $this->lineLinker(), $this->ids))(new AddLineCommand(self::MARIA, $receiptId, $kind, $text, $unit, $quantity, $amountCents));
    }

    private function link(string $receiptId, string $lineId, string $productId): void
    {
        (new LinkLineHandler($this->updater(), $this->catalog))(new LinkLineCommand(self::MARIA, $receiptId, $lineId, $productId));
    }

    private function getReceipt(string $actor, string $receiptId): ReceiptView
    {
        return (new GetReceiptHandler($this->updater(), $this->access(), $this->catalog, $this->users, $this->supermarkets))(new GetReceiptQuery($actor, $receiptId));
    }

    private function myReceipts(string $actor, ?string $listId = null): MyReceiptsView
    {
        return (new GetMyReceiptsHandler($this->receipts, $this->lists, $this->users, $this->supermarkets))(new GetMyReceiptsQuery($actor, $listId));
    }

    /**
     * @return list<MonthlySpending>
     */
    private function spending(string $actor, ?string $listId = null): array
    {
        return (new GetSpendingHandler($this->lists, new InMemorySpendingReadModel($this->receipts), $this->supermarkets))(new GetSpendingQuery($actor, $listId));
    }
}
