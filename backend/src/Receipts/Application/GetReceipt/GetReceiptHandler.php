<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetReceipt;

use App\Receipts\Application\ReceiptAccess;
use App\Receipts\Application\ReceiptProduct;
use App\Receipts\Application\ReceiptProductCatalog;
use App\Receipts\Application\ReceiptRole;
use App\Receipts\Application\ReceiptSupermarkets;
use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Application\ReceiptUserDirectory;
use App\Receipts\Application\ReceiptViews;
use App\Receipts\Domain\Model\ReceiptLine;
use App\Receipts\Domain\Model\Recipient;
use App\Receipts\Domain\ValueObject\ProductId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * A receipt for its review (PD-66, PD-67): its lines with the linked or suggested product and
 * the difference between lines and total, for its owner, a recipient or a member of a linked list
 * (PD-184). Only the owner gets its link, recipients and linked lists.
 */
final readonly class GetReceiptHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptAccess $access,
        private ReceiptProductCatalog $catalog,
        private ReceiptUserDirectory $users,
        private ReceiptSupermarkets $supermarkets,
    ) {
    }

    public function __invoke(GetReceiptQuery $query): ReceiptView
    {
        $actor = UserId::fromString($query->actorId);
        $receipt = $this->updater->load($query->actorId, $query->receiptId);
        $role = $this->access->assertCanSee($receipt, $actor);
        $isOwner = ReceiptRole::Owner === $role;

        $userIds = [$receipt->ownerId()];
        if ($isOwner) {
            foreach ($receipt->recipients() as $recipient) {
                $userIds[] = $recipient->userId;
            }
        }
        $usernames = $this->users->usernamesOf($userIds);

        $productIds = [];
        foreach ($receipt->lines() as $line) {
            foreach ([$line->linkedProductId(), $line->suggestedProductId()] as $productId) {
                if (null !== $productId) {
                    $productIds[$productId->value()] = $productId;
                }
            }
        }
        $products = [] === $productIds ? [] : $this->catalog->findByIds(array_values($productIds));

        return new ReceiptView(
            $receipt->id()->value(),
            $receipt->status()->value,
            $role->value,
            $receipt->supermarketId()->value(),
            ReceiptViews::supermarketName($receipt, $this->supermarkets->namesOf([$receipt->supermarketId()])),
            $receipt->date()?->value(),
            $receipt->total()?->cents(),
            ReceiptViews::owner($receipt, $usernames),
            ReceiptViews::uploadedAt($receipt),
            $receipt->difference()?->signedCents(),
            array_map(static fn (ReceiptLine $line): ReceiptLineView => self::lineView($line, $products), $receipt->lines()),
            $isOwner ? $receipt->shareToken()->value() : null,
            $isOwner ? array_map(static fn (Recipient $recipient): ReceiptUserView => ReceiptViews::user($recipient->userId, $usernames), $receipt->recipients()) : [],
            $isOwner ? $this->access->listsThrough($receipt, $actor) : [],
            $receipt->lastRereadFailed(),
        );
    }

    /**
     * @param array<string, ReceiptProduct> $products
     */
    private static function lineView(ReceiptLine $line, array $products): ReceiptLineView
    {
        $linked = $line->linkedProductId();
        $suggested = $line->suggestedProductId();
        $suggestedProduct = null === $suggested ? null : ($products[$suggested->value()] ?? null);

        return new ReceiptLineView(
            $line->id()->value(),
            $line->kind()->value,
            $line->text()->value(),
            $line->quantity()?->unit()->value,
            $line->quantity()?->value(),
            $line->amount()->cents(),
            null === $linked ? null : self::productView($linked, $products[$linked->value()] ?? null),
            // A suggestion the catalog no longer knows is no suggestion at all.
            null === $suggested || null === $suggestedProduct ? null : self::productView($suggested, $suggestedProduct),
        );
    }

    private static function productView(ProductId $id, ?ReceiptProduct $product): ReceiptLineProductView
    {
        return null === $product
            ? new ReceiptLineProductView($id->value(), null, null, false)
            : new ReceiptLineProductView($id->value(), $product->name, $product->brand, $product->available);
    }
}
