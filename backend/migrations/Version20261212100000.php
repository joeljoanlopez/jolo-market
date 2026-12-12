<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The rewrite status of a suggestion (E27, PD-225) and when the current rewrite started, to show one running
 * for more than 45 minutes as failed. Suggestions sent before E27 have no status, so they start as failed and
 * can be retried (PD-228).
 */
final class Version20261212100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the rewrite status of each suggestion (E27).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE suggestion
                ADD rewrite_status VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'failed' COMMENT 'rewriting, rewritten or failed (PD-225)',
                ADD rewrite_started_at DATETIME(6) DEFAULT NULL COMMENT 'When it was sent or last retried'
            SQL);
        $this->addSql('UPDATE suggestion SET rewrite_started_at = created_at');
        $this->addSql('ALTER TABLE suggestion MODIFY rewrite_status VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT \'rewriting, rewritten or failed (PD-225)\', MODIFY rewrite_started_at DATETIME(6) NOT NULL COMMENT \'When it was sent or last retried\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE suggestion DROP rewrite_status, DROP rewrite_started_at');
    }
}
