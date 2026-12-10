<?php

declare(strict_types=1);

namespace App\Receipts\Application\ManageReceipt;

use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ShareTokenGenerator;
use App\Shared\Domain\ValueObject\UserId;

/**
 * PD-184: the owner replaces the link; the old one stops working and the recipients stay.
 */
final readonly class RegenerateReceiptShareTokenHandler
{
    public function __construct(
        private ReceiptUpdater $updater,
        private ShareTokenGenerator $tokens,
    ) {
    }

    /**
     * @return string the new share token
     */
    public function __invoke(RegenerateReceiptShareTokenCommand $command): string
    {
        $actor = UserId::fromString($command->actorId);
        // Generated once, so a retry keeps the same token (PD-43).
        $token = $this->tokens->generate();
        $this->updater->update($command->actorId, $command->receiptId, static function (Receipt $receipt) use ($actor, $token): void {
            $receipt->regenerateShareToken($actor, $token);
        });

        return $token->value();
    }
}
