<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Issue;

/**
 * One field of an issue template (PD-210). A dropdown answer must be one of its options; when it is
 * not, the fallback is used ("Otra" for the area, "Producción" for the environment), or no answer.
 */
final readonly class TemplateField
{
    /**
     * @param list<string> $options
     */
    public function __construct(
        public string $id,
        public string $label,
        public FieldKind $kind,
        public array $options = [],
        public bool $multiple = false,
        public ?string $render = null,
        public ?string $fallback = null,
    ) {
    }
}
