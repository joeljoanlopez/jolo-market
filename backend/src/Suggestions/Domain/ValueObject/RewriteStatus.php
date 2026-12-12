<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\ValueObject;

/**
 * Where the issue AI's rewrite of a suggestion stands (PD-225).
 */
enum RewriteStatus: string
{
    case Rewriting = 'rewriting';
    case Rewritten = 'rewritten';
    case Failed = 'failed';
}
