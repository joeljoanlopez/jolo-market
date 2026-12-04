<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Security;

use App\Recipes\Domain\Port\ShareTokenGenerator;
use App\Recipes\Domain\ValueObject\ShareToken;

/**
 * 256 random bits, base64url without padding (43 characters), like the links of lists.
 */
final readonly class RandomShareTokenGenerator implements ShareTokenGenerator
{
    public function generate(): ShareToken
    {
        return ShareToken::fromString(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }
}
