<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the recipe, recipe_recipient, recipe_list and recipe_ingredient tables (E18).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE recipe (
                id BINARY(16) NOT NULL,
                owner_id BINARY(16) NOT NULL,
                share_token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Secret of the recipe link (PD-136)',
                name VARCHAR(80) NOT NULL,
                version INT UNSIGNED NOT NULL COMMENT 'Moves on every change: ETag and optimistic lock (PD-43, PD-174)',
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                PRIMARY KEY (id),
                UNIQUE INDEX uniq_recipe_share_token (share_token),
                INDEX idx_recipe_owner (owner_id)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE recipe_recipient (
                recipe_id BINARY(16) NOT NULL,
                user_id BINARY(16) NOT NULL,
                joined_at DATETIME(6) NOT NULL,
                PRIMARY KEY (recipe_id, user_id),
                INDEX idx_recipe_recipient_user (user_id),
                CONSTRAINT fk_recipe_recipient_recipe FOREIGN KEY (recipe_id) REFERENCES recipe (id) ON DELETE CASCADE
            )
            SQL);
        // No foreign key to shopping_list: lists belong to another context, which tells Recipes when
        // one is deleted or its owner leaves it (PD-139, PD-170).
        $this->addSql(<<<'SQL'
            CREATE TABLE recipe_list (
                recipe_id BINARY(16) NOT NULL,
                list_id BINARY(16) NOT NULL,
                position SMALLINT UNSIGNED NOT NULL COMMENT '0-based order in which the lists were linked',
                PRIMARY KEY (recipe_id, list_id),
                INDEX idx_recipe_list_list (list_id),
                CONSTRAINT fk_recipe_list_recipe FOREIGN KEY (recipe_id) REFERENCES recipe (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE recipe_ingredient (
                id BINARY(16) NOT NULL,
                recipe_id BINARY(16) NOT NULL,
                type VARCHAR(16) NOT NULL COMMENT 'free_text or product',
                text VARCHAR(120) DEFAULT NULL,
                product_id BINARY(16) DEFAULT NULL,
                quantity TINYINT UNSIGNED NOT NULL,
                position SMALLINT UNSIGNED NOT NULL COMMENT '0-based order in the recipe',
                PRIMARY KEY (id),
                INDEX idx_recipe_ingredient_recipe_position (recipe_id, position),
                CONSTRAINT fk_recipe_ingredient_recipe FOREIGN KEY (recipe_id) REFERENCES recipe (id) ON DELETE CASCADE
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE recipe_ingredient');
        $this->addSql('DROP TABLE recipe_list');
        $this->addSql('DROP TABLE recipe_recipient');
        $this->addSql('DROP TABLE recipe');
    }
}
