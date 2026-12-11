<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetAllSuggestions;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidSuggestionsPage extends InvalidArgument
{
    public static function state(): self
    {
        return new self('The state must be open or closed.');
    }

    public static function page(): self
    {
        return new self('The page must be 1 or more.');
    }
}
