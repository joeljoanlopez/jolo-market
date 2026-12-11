<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

/**
 * An open issue is an active suggestion; a closed one is closed (PD-204).
 */
enum IssueState: string
{
    case Open = 'open';
    case Closed = 'closed';
}
