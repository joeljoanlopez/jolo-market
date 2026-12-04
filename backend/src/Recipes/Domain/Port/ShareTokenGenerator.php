<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Port;

use App\Recipes\Domain\ValueObject\ShareToken;

/**
 * Source of new share tokens: at least 128 random bits, URL-safe (PD-2, PD-136).
 */
interface ShareTokenGenerator
{
    public function generate(): ShareToken;
}
