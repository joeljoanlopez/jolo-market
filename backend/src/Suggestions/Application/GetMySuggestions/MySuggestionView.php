<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetMySuggestions;

final readonly class MySuggestionView
{
    public const string UNKNOWN_STATUS = 'unknown';

    /**
     * @param string|null $type          feature, change, bug, or null for "Sin tipo"
     * @param string      $status        open, closed, or unknown when GitHub did not say
     * @param string      $rewriteStatus rewriting, rewritten or failed (PD-225)
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $type,
        public string $createdAt,
        public int $issueNumber,
        public string $issueUrl,
        public string $status,
        public string $rewriteStatus,
    ) {
    }
}
