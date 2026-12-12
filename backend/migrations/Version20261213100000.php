<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Whether the last re-read of a receipt read nothing and the previous draft was kept (E28, PD-238). No receipt
 * was re-read before E28.
 */
final class Version20261213100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember a failed re-read of each receipt (E28).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE receipt ADD last_reread_failed TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'The last re-read read nothing (PD-238)\'');
        $this->addSql('ALTER TABLE receipt MODIFY last_reread_failed TINYINT(1) NOT NULL COMMENT \'The last re-read read nothing (PD-238)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE receipt DROP last_reread_failed');
    }
}
