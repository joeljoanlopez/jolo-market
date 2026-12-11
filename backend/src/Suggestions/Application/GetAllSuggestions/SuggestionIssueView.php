<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetAllSuggestions;

final readonly class SuggestionIssueView
{
    /**
     * @param string|null $type   feature, change, bug, or null for an issue labelled "suggestion"
     * @param string      $status open or closed
     * @param string|null $author the username of whoever sent it from the app; null for an issue opened on GitHub
     */
    public function __construct(
        public int $number,
        public string $title,
        public ?string $type,
        public string $status,
        public string $createdAt,
        public string $issueUrl,
        public ?string $author,
    ) {
    }
}
