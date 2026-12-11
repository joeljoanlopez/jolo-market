<?php

declare(strict_types=1);

namespace App\Suggestions\Application\SubmitSuggestion;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidSuggestionType extends InvalidArgument
{
    public static function create(): self
    {
        return new self('A suggestion type must be feature, change or bug.');
    }
}
