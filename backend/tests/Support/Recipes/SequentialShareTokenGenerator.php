<?php

declare(strict_types=1);

namespace App\Tests\Support\Recipes;

use App\Recipes\Domain\Port\ShareTokenGenerator;
use App\Recipes\Domain\ValueObject\ShareToken;

/**
 * Predictable tokens: nth(1), nth(2)...
 */
final class SequentialShareTokenGenerator implements ShareTokenGenerator
{
    private int $next = 1;

    public static function nth(int $n): string
    {
        return \sprintf('recipe-token-%021d', $n);
    }

    public function generate(): ShareToken
    {
        return ShareToken::fromString(self::nth($this->next++));
    }
}
