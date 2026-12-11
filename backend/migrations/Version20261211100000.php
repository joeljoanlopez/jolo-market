<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Suggestions (E25, PD-204): each one keeps its author and the GitHub issue it opened. Only the text and the issue
 * are stored; the status is read live from GitHub (PD-211) and the audio of a voice note is never kept.
 */
final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the suggestion table (E25).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE suggestion (
                id BINARY(16) NOT NULL,
                author_id BINARY(16) NOT NULL,
                text TEXT NOT NULL COMMENT '10 to 5000 characters (PD-209)',
                type VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'feature, change or bug; NULL is "Sin tipo" (PD-207)',
                issue_number INT UNSIGNED NOT NULL,
                issue_url VARCHAR(255) NOT NULL,
                issue_title VARCHAR(255) NOT NULL COMMENT 'Rewritten by the issue AI (PD-214)',
                created_at DATETIME(6) NOT NULL,
                PRIMARY KEY (id),
                UNIQUE INDEX uniq_suggestion_issue_number (issue_number),
                INDEX idx_suggestion_author_created (author_id, created_at)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE suggestion');
    }
}
