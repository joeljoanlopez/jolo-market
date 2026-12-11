<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Persistence\Dbal;

use App\Shared\Domain\ValueObject\UserId;
use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use App\Shared\Infrastructure\Persistence\Dbal\DbalDateTime;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\RewriteStatus;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Stores the aggregate in suggestion. Only the issue title, the type (PD-214) and the rewrite status (PD-225) change
 * after it is sent; the last save wins (PD-225).
 */
final readonly class DbalSuggestionRepository implements SuggestionRepository
{
    private const string COLUMNS = 'id, author_id, text, type, issue_number, issue_url, issue_title, created_at, rewrite_status, rewrite_started_at';

    public function __construct(private Connection $connection)
    {
    }

    public function save(Suggestion $suggestion): void
    {
        $this->connection->executeStatement(
            'INSERT INTO suggestion ('.self::COLUMNS.') VALUES (:id, :author_id, :text, :type, :issue_number, :issue_url, :issue_title, :created_at, :rewrite_status, :rewrite_started_at)'
            .' ON DUPLICATE KEY UPDATE type = VALUES(type), issue_title = VALUES(issue_title),'
            .' rewrite_status = VALUES(rewrite_status), rewrite_started_at = VALUES(rewrite_started_at)',
            [
                'id' => BinaryUuid::toDatabase($suggestion->id()->value()),
                'author_id' => BinaryUuid::toDatabase($suggestion->authorId()->value()),
                'text' => $suggestion->text()->value(),
                'type' => $suggestion->type()?->value,
                'issue_number' => $suggestion->issue()->number(),
                'issue_url' => $suggestion->issue()->url(),
                'issue_title' => $suggestion->issue()->title(),
                'created_at' => DbalDateTime::toDatabase($suggestion->createdAt()),
                'rewrite_status' => $suggestion->storedRewriteStatus()->value,
                'rewrite_started_at' => DbalDateTime::toDatabase($suggestion->rewriteStartedAt()),
            ],
            ['id' => ParameterType::BINARY, 'author_id' => ParameterType::BINARY, 'issue_number' => ParameterType::INTEGER],
        );
    }

    public function find(SuggestionId $id): ?Suggestion
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM suggestion WHERE id = :id',
            ['id' => BinaryUuid::toDatabase($id->value())],
            ['id' => ParameterType::BINARY],
        );

        return false === $row ? null : self::suggestion($row);
    }

    public function byAuthor(UserId $authorId): array
    {
        return $this->suggestions($this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM suggestion WHERE author_id = :author ORDER BY created_at DESC, id DESC',
            ['author' => BinaryUuid::toDatabase($authorId->value())],
            ['author' => ParameterType::BINARY],
        ));
    }

    public function byIssueNumbers(array $numbers): array
    {
        if ([] === $numbers) {
            return [];
        }

        return $this->suggestions($this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM suggestion WHERE issue_number IN (:numbers) ORDER BY issue_number',
            ['numbers' => $numbers],
            ['numbers' => ArrayParameterType::INTEGER],
        ));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Suggestion>
     */
    private function suggestions(array $rows): array
    {
        return array_map(self::suggestion(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function suggestion(array $row): Suggestion
    {
        return Suggestion::reconstitute(
            SuggestionId::fromString(BinaryUuid::fromDatabase(self::string($row, 'id'))),
            UserId::fromString(BinaryUuid::fromDatabase(self::string($row, 'author_id'))),
            SuggestionText::fromString(self::string($row, 'text')),
            null === $row['type'] ? null : SuggestionType::from(self::string($row, 'type')),
            IssueReference::of((int) self::string($row, 'issue_number'), self::string($row, 'issue_url'), self::string($row, 'issue_title')),
            DbalDateTime::fromDatabase(self::string($row, 'created_at')),
            RewriteStatus::from(self::string($row, 'rewrite_status')),
            DbalDateTime::fromDatabase(self::string($row, 'rewrite_started_at')),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function string(array $row, string $column): string
    {
        $value = $row[$column];

        return \is_string($value) || \is_int($value) ? (string) $value : throw new \UnexpectedValueException('Unexpected value of suggestion.'.$column.'.');
    }
}
