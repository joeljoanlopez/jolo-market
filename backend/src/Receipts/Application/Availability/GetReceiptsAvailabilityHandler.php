<?php

declare(strict_types=1);

namespace App\Receipts\Application\Availability;

use App\Receipts\Application\ReceiptAiAvailability;

/**
 * What the SPA shows of receipts: "Volver a leer" needs the receipt AI (PD-236). Read by Identity for the session.
 */
final readonly class GetReceiptsAvailabilityHandler
{
    public function __construct(private ReceiptAiAvailability $ai)
    {
    }

    public function __invoke(): ReceiptsAvailability
    {
        return new ReceiptsAvailability($this->ai->isConfigured());
    }
}
