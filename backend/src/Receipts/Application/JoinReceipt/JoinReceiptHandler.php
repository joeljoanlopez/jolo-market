<?php

declare(strict_types=1);

namespace App\Receipts\Application\JoinReceipt;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Model\ReceiptNotFound;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\InvalidShareToken;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Opening the secret link saves the receipt in the actor's receipts as shared (PD-182):
 * idempotent, and a no-op for the owner. An unknown, malformed or regenerated link is not found.
 */
final readonly class JoinReceiptHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ReceiptRepository $receipts,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the id of the receipt
     */
    public function __invoke(JoinReceiptCommand $command): string
    {
        try {
            $token = ShareToken::fromString($command->shareToken);
        } catch (InvalidShareToken) {
            throw ReceiptNotFound::byLink();
        }
        $actor = UserId::fromString($command->actorId);

        // Looked up by token on every attempt, so a link regenerated meanwhile no longer works.
        return $this->updater->updateLoaded(
            fn (): Receipt => $this->receipts->findByShareToken($token) ?? throw ReceiptNotFound::byLink(),
            function (Receipt $receipt) use ($actor): string {
                $receipt->join($actor, $this->clock->now());

                return $receipt->id()->value();
            },
        );
    }
}
