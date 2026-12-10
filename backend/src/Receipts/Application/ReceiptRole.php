<?php

declare(strict_types=1);

namespace App\Receipts\Application;

/**
 * Why a user can see a receipt (PD-182 to PD-184). A recipient who is also a member of a linked
 * list is a recipient, so they can still stop following it.
 */
enum ReceiptRole: string
{
    case Owner = 'owner';
    case Recipient = 'recipient';
    case ListMember = 'listMember';
}
