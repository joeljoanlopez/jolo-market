<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Issue;

/**
 * The kinds of field of a GitHub issue form that the templates use.
 */
enum FieldKind: string
{
    case Textarea = 'textarea';
    case Input = 'input';
    case Dropdown = 'dropdown';
}
