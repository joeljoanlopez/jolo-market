<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Application\GetMyReceipts\ReceiptSummary;
use App\Receipts\Application\GetReceipt\ReceiptUserView;
use App\Receipts\Domain\Model\Receipt;
use App\Shared\Domain\ValueObject\UserId;

/**
 * What the receipt queries share.
 */
final class ReceiptViews
{
    public const string DATE_TIME_FORMAT = \DATE_ATOM;

    /**
     * @param array<string, string> $usernames        by user id
     * @param array<string, string> $supermarketNames by supermarket id
     * @param list<UserList>        $lists            the viewer's lists the receipt is linked to
     */
    public static function summary(Receipt $receipt, array $usernames, array $supermarketNames, array $lists): ReceiptSummary
    {
        return new ReceiptSummary(
            $receipt->id()->value(),
            $receipt->status()->value,
            $receipt->supermarketId()->value(),
            self::supermarketName($receipt, $supermarketNames),
            $receipt->date()?->value(),
            $receipt->total()?->cents(),
            self::owner($receipt, $usernames),
            self::uploadedAt($receipt),
            $lists,
        );
    }

    /**
     * @param array<string, string> $usernames by user id
     */
    public static function owner(Receipt $receipt, array $usernames): ReceiptUserView
    {
        return self::user($receipt->ownerId(), $usernames);
    }

    /**
     * @param array<string, string> $usernames by user id
     */
    public static function user(UserId $userId, array $usernames): ReceiptUserView
    {
        return new ReceiptUserView($userId->value(), $usernames[$userId->value()] ?? '');
    }

    /**
     * @param array<string, string> $supermarketNames by supermarket id
     */
    public static function supermarketName(Receipt $receipt, array $supermarketNames): string
    {
        return $supermarketNames[$receipt->supermarketId()->value()] ?? $receipt->supermarketId()->value();
    }

    public static function uploadedAt(Receipt $receipt): string
    {
        return $receipt->uploadedAt()->setTimezone(new \DateTimeZone('UTC'))->format(self::DATE_TIME_FORMAT);
    }
}
