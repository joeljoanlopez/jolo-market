<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Port;

use App\Receipts\Domain\ValueObject\ReceiptId;

/**
 * Keeps one photo per receipt, named by the receipt id only (PD-68).
 */
interface ReceiptPhotoStorage
{
    public function store(ReceiptId $id, string $contents): void;

    /**
     * @return string|null the stored bytes, or null when there is no photo
     */
    public function read(ReceiptId $id): ?string;

    /**
     * Stores the photo of $from as the photo of $to too, for a copy of the receipt (PD-186).
     * Nothing is stored when $from has no photo.
     */
    public function copy(ReceiptId $from, ReceiptId $to): void;

    /**
     * Idempotent: deleting a missing photo is not an error.
     */
    public function delete(ReceiptId $id): void;
}
