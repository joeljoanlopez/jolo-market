<?php

declare(strict_types=1);

namespace App\Receipts\Application\GetReceipt;

use App\Receipts\Application\UserList;

/**
 * The receipt as the actor sees it. $role is "owner", "recipient" or "listMember" (PD-184). Only
 * the owner gets the share token, the recipients and the linked lists.
 */
final readonly class ReceiptView
{
    /**
     * @param 'reading'|'draft'|'confirmed'    $status
     * @param 'owner'|'recipient'|'listMember' $role
     * @param string|null                      $date             "YYYY-MM-DD"
     * @param string                           $uploadedAt       ISO 8601
     * @param int|null                         $differenceCents  products − discounts − total; null without a total (PD-66)
     * @param list<ReceiptLineView>            $lines
     * @param list<ReceiptUserView>            $recipients       in the order they joined
     * @param list<UserList>                   $linkedLists
     * @param bool                             $lastRereadFailed the last re-read read nothing and the draft was kept (PD-238)
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $role,
        public string $supermarketId,
        public string $supermarketName,
        public ?string $date,
        public ?int $totalCents,
        public ReceiptUserView $owner,
        public string $uploadedAt,
        public ?int $differenceCents,
        public array $lines,
        public ?string $shareToken,
        public array $recipients,
        public array $linkedLists,
        public bool $lastRereadFailed,
    ) {
    }
}
