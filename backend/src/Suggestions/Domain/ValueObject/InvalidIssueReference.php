<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidIssueReference extends InvalidArgument
{
    public static function number(): self
    {
        return new self('An issue number must be positive.');
    }

    public static function url(): self
    {
        return new self('An issue URL must be an https URL.');
    }

    public static function title(): self
    {
        return new self('An issue must have a title.');
    }
}
