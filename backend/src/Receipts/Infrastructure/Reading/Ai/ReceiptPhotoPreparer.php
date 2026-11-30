<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ai;

/**
 * Makes the photo small enough to send to the AI (E10.40).
 */
interface ReceiptPhotoPreparer
{
    /**
     * @return string|null a JPEG, or null when the photo could not be prepared
     */
    public function forAi(string $photo): ?string;
}
