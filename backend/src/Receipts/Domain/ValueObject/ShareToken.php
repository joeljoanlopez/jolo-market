<?php

declare(strict_types=1);

namespace App\Receipts\Domain\ValueObject;

/**
 * The secret of a receipt's link (PD-182), with the format of a list's (PD-2): base64url
 * without padding, at least 22 characters (128 bits). It is used only to follow the receipt; the
 * receipt is then reached by id.
 */
final readonly class ShareToken
{
    private const string PATTERN = '/^[A-Za-z0-9_-]{22,64}$/D';

    private function __construct(private string $value)
    {
    }

    public static function fromString(#[\SensitiveParameter] string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidShareToken::malformed();
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return hash_equals($this->value, $other->value);
    }
}
