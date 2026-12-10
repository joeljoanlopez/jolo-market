<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Receipts belong to a user (E23, PD-182): an owner, a share link, recipients and linked lists instead of one
 * list. Existing receipts move to their uploader and stay linked to their list (PD-187); when the uploader is
 * no longer in that list its owner takes them, and a receipt whose list is gone stays its uploader's, unlinked
 * (PD-192). Lists belong to another context, so there are no foreign keys to them (PD-183).
 */
final class Version20261210100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give receipts an owner, a share token, recipients and linked lists (E23).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE receipt
                ADD owner_id BINARY(16) DEFAULT NULL AFTER id,
                ADD share_token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'Secret of the receipt link (PD-182)' AFTER owner_id,
                ADD duplicated_from BINARY(16) DEFAULT NULL COMMENT 'The receipt this one is a copy of (PD-186)' AFTER share_token
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE receipt_recipient (
                receipt_id BINARY(16) NOT NULL,
                user_id BINARY(16) NOT NULL,
                joined_at DATETIME(6) NOT NULL,
                PRIMARY KEY (receipt_id, user_id),
                INDEX idx_receipt_recipient_user (user_id),
                CONSTRAINT fk_receipt_recipient_receipt FOREIGN KEY (receipt_id) REFERENCES receipt (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE receipt_list (
                receipt_id BINARY(16) NOT NULL,
                list_id BINARY(16) NOT NULL,
                position SMALLINT UNSIGNED NOT NULL COMMENT '0-based order in which the lists were linked',
                PRIMARY KEY (receipt_id, list_id),
                INDEX idx_receipt_list_list (list_id),
                CONSTRAINT fk_receipt_list_receipt FOREIGN KEY (receipt_id) REFERENCES receipt (id) ON DELETE CASCADE
            )
            SQL);

        // PD-187, PD-192: the uploader, unless the list still exists and they are neither its owner nor a member.
        $this->addSql(<<<'SQL'
            UPDATE receipt r
            LEFT JOIN shopping_list l ON l.id = r.list_id
            SET r.owner_id = CASE
                WHEN l.id IS NULL THEN r.uploader_id
                WHEN l.owner_id = r.uploader_id THEN r.uploader_id
                WHEN EXISTS (SELECT 1 FROM list_member m WHERE m.list_id = l.id AND m.user_id = r.uploader_id) THEN r.uploader_id
                ELSE l.owner_id
            END
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO receipt_list (receipt_id, list_id, position)
            SELECT r.id, r.list_id, 0 FROM receipt r JOIN shopping_list l ON l.id = r.list_id
            SQL);
        // 256 random bits, base64url without padding (43 characters), like RandomShareTokenGenerator.
        $this->addSql(<<<'SQL'
            UPDATE receipt
            SET share_token = TRIM(TRAILING '=' FROM REPLACE(REPLACE(TO_BASE64(RANDOM_BYTES(32)), '+', '-'), '/', '_'))
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE receipt
                MODIFY owner_id BINARY(16) NOT NULL,
                MODIFY share_token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Secret of the receipt link (PD-182)',
                ADD UNIQUE INDEX uniq_receipt_share_token (share_token),
                ADD INDEX idx_receipt_owner (owner_id),
                ADD CONSTRAINT fk_receipt_duplicated_from FOREIGN KEY (duplicated_from) REFERENCES receipt (id) ON DELETE SET NULL,
                DROP INDEX idx_receipt_list,
                DROP COLUMN list_id,
                DROP COLUMN uploader_id
            SQL);
    }

    /**
     * Back to one list per receipt: the first linked list, and the owner as uploader. Receipts linked to no list
     * cannot be kept, as the old model has no place for them.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE receipt ADD list_id BINARY(16) DEFAULT NULL AFTER id, ADD uploader_id BINARY(16) DEFAULT NULL AFTER supermarket_id');
        $this->addSql(<<<'SQL'
            UPDATE receipt r
            JOIN receipt_list rl ON rl.receipt_id = r.id AND rl.position = (SELECT MIN(position) FROM receipt_list f WHERE f.receipt_id = r.id)
            SET r.list_id = rl.list_id, r.uploader_id = r.owner_id
            SQL);
        $this->addSql('UPDATE receipt SET duplicated_from = NULL');
        $this->addSql('DELETE FROM receipt WHERE list_id IS NULL');
        $this->addSql('DROP TABLE receipt_list');
        $this->addSql('DROP TABLE receipt_recipient');
        $this->addSql(<<<'SQL'
            ALTER TABLE receipt
                DROP FOREIGN KEY fk_receipt_duplicated_from,
                DROP INDEX uniq_receipt_share_token,
                DROP INDEX idx_receipt_owner,
                DROP COLUMN duplicated_from,
                DROP COLUMN share_token,
                DROP COLUMN owner_id,
                MODIFY list_id BINARY(16) NOT NULL,
                MODIFY uploader_id BINARY(16) NOT NULL,
                ADD INDEX idx_receipt_list (list_id)
            SQL);
    }
}
