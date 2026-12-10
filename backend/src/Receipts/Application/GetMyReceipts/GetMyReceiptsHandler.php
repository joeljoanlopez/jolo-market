<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetMyReceipts;

use App\Receipts\Application\ReceiptAccess;
use App\Receipts\Application\ReceiptIds;
use App\Receipts\Application\ReceiptListNotFound;
use App\Receipts\Application\ReceiptSupermarkets;
use App\Receipts\Application\ReceiptUserDirectory;
use App\Receipts\Application\ReceiptViews;
use App\Receipts\Application\UserList;
use App\Receipts\Application\UserLists;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-189, PD-190: every receipt the actor can access (owned, followed by link or linked to one of
 * their lists), each once, or only those linked to one of their lists. Still being read or waiting
 * for review go apart, newest upload first; confirmed ones go newest date first, and those of the
 * same day by upload.
 */
final readonly class GetMyReceiptsHandler
{
    public function __construct(
        private ReceiptRepository $receipts,
        private UserLists $lists,
        private ReceiptUserDirectory $users,
        private ReceiptSupermarkets $supermarkets,
    ) {
    }

    public function __invoke(GetMyReceiptsQuery $query): MyReceiptsView
    {
        $actor = UserId::fromString($query->actorId);
        $actorLists = $this->lists->listsOf($actor);

        if (null === $query->listId) {
            $listIds = array_map(static fn (UserList $list): ListId => ListId::fromString($list->id), $actorLists);
            $receipts = $this->receipts->findAccessibleBy($actor, $listIds);
        } else {
            $listId = ReceiptIds::list($query->listId);
            if (!$this->lists->canAccess($actor, $listId)) {
                throw ReceiptListNotFound::withId($query->listId);
            }
            $receipts = $this->receipts->findLinkedToList($listId);
        }

        $owners = [];
        $supermarkets = [];
        foreach ($receipts as $receipt) {
            $owners[$receipt->ownerId()->value()] = $receipt->ownerId();
            $supermarkets[$receipt->supermarketId()->value()] = $receipt->supermarketId();
        }
        $usernames = [] === $owners ? [] : $this->users->usernamesOf(array_values($owners));
        $names = [] === $supermarkets ? [] : $this->supermarkets->namesOf(array_values($supermarkets));

        $pending = array_values(array_filter($receipts, static fn (Receipt $receipt): bool => !$receipt->isConfirmed()));
        $confirmed = array_values(array_filter($receipts, static fn (Receipt $receipt): bool => $receipt->isConfirmed()));
        usort($pending, static fn (Receipt $a, Receipt $b): int => [$b->uploadedAt(), $b->id()->value()] <=> [$a->uploadedAt(), $a->id()->value()]);
        usort($confirmed, static fn (Receipt $a, Receipt $b): int => [$b->date()?->value(), $b->uploadedAt(), $b->id()->value()] <=> [$a->date()?->value(), $a->uploadedAt(), $a->id()->value()]);

        $summary = static fn (Receipt $receipt): ReceiptSummary => ReceiptViews::summary($receipt, $usernames, $names, ReceiptAccess::linkedAmong($receipt, $actorLists));

        return new MyReceiptsView(array_map($summary, $pending), array_map($summary, $confirmed));
    }
}
