<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Persistence\Dbal;

use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\Recipient;
use App\Recipes\Domain\Port\RecipeChangedConcurrently;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;
use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use App\Shared\Infrastructure\Persistence\Dbal\DbalDateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Stores the aggregate in recipe, recipe_recipient, recipe_ingredient and recipe_list. Saving a
 * loaded recipe updates its row only while the stored version is still the loaded one (optimistic
 * lock, PD-43), then rewrites its recipients, ingredients and links in the same transaction.
 */
final readonly class DbalRecipeRepository implements RecipeRepository
{
    private const string FREE_TEXT = 'free_text';
    private const string PRODUCT = 'product';

    public function __construct(private Connection $connection)
    {
    }

    public function save(Recipe $recipe): void
    {
        $this->connection->transactional(function (Connection $connection) use ($recipe): void {
            $id = BinaryUuid::toDatabase($recipe->id()->value());
            $mutable = [
                'share_token' => $recipe->shareToken()->value(),
                'name' => $recipe->name()->value(),
                'version' => $recipe->version(),
                'updated_at' => DbalDateTime::toDatabase($recipe->updatedAt()),
            ];

            if (0 === $recipe->loadedVersion()) {
                $connection->insert(
                    'recipe',
                    ['id' => $id, 'owner_id' => BinaryUuid::toDatabase($recipe->ownerId()->value()), ...$mutable, 'created_at' => DbalDateTime::toDatabase($recipe->createdAt())],
                    ['id' => ParameterType::BINARY, 'owner_id' => ParameterType::BINARY, 'version' => ParameterType::INTEGER],
                );
            } else {
                $updated = $connection->update(
                    'recipe',
                    $mutable,
                    ['id' => $id, 'version' => $recipe->loadedVersion()],
                    ['id' => ParameterType::BINARY, 'version' => ParameterType::INTEGER],
                );
                if (1 !== (int) $updated) {
                    throw RecipeChangedConcurrently::withId($recipe->id()->value());
                }
                foreach (['recipe_recipient', 'recipe_ingredient', 'recipe_list'] as $table) {
                    $connection->delete($table, ['recipe_id' => $id], ['recipe_id' => ParameterType::BINARY]);
                }
            }

            foreach ($recipe->recipients() as $recipient) {
                $connection->insert(
                    'recipe_recipient',
                    ['recipe_id' => $id, 'user_id' => BinaryUuid::toDatabase($recipient->userId->value()), 'joined_at' => DbalDateTime::toDatabase($recipient->joinedAt)],
                    ['recipe_id' => ParameterType::BINARY, 'user_id' => ParameterType::BINARY],
                );
            }
            foreach ($recipe->ingredients() as $position => $ingredient) {
                $this->insertIngredient($connection, $id, $position, $ingredient);
            }
            foreach ($recipe->linkedListIds() as $position => $listId) {
                $connection->insert(
                    'recipe_list',
                    ['recipe_id' => $id, 'list_id' => BinaryUuid::toDatabase($listId->value()), 'position' => $position],
                    ['recipe_id' => ParameterType::BINARY, 'list_id' => ParameterType::BINARY, 'position' => ParameterType::INTEGER],
                );
            }
        });
    }

    public function remove(Recipe $recipe): void
    {
        // Recipients, ingredients and links go with it (ON DELETE CASCADE).
        $this->connection->delete('recipe', ['id' => BinaryUuid::toDatabase($recipe->id()->value())], ['id' => ParameterType::BINARY]);
    }

    public function findById(RecipeId $id): ?Recipe
    {
        return $this->findOneWhere('id = ?', BinaryUuid::toDatabase($id->value()), ParameterType::BINARY);
    }

    public function findByShareToken(ShareToken $shareToken): ?Recipe
    {
        // share_token is ascii_bin, so the comparison is case-sensitive.
        return $this->findOneWhere('share_token = ?', $shareToken->value(), ParameterType::STRING);
    }

    public function findByUser(UserId $userId): array
    {
        $user = BinaryUuid::toDatabase($userId->value());

        return $this->findAll($this->connection->fetchFirstColumn(
            'SELECT id FROM recipe WHERE owner_id = ? UNION SELECT recipe_id FROM recipe_recipient WHERE user_id = ?',
            [$user, $user],
            [ParameterType::BINARY, ParameterType::BINARY],
        ));
    }

    public function findLinkedToLists(array $listIds): array
    {
        if ([] === $listIds) {
            return [];
        }

        return $this->findAll($this->connection->fetchFirstColumn(
            'SELECT DISTINCT recipe_id FROM recipe_list WHERE list_id IN (?)',
            [array_map(static fn (ListId $id): string => BinaryUuid::toDatabase($id->value()), $listIds)],
            [ArrayParameterType::BINARY],
        ));
    }

    /**
     * @param list<mixed> $ids binary ids
     *
     * @return list<Recipe>
     */
    private function findAll(array $ids): array
    {
        $recipes = [];
        foreach ($ids as $id) {
            $recipe = $this->findOneWhere('id = ?', DbalValue::string($id), ParameterType::BINARY);
            if (null !== $recipe) {
                $recipes[] = $recipe;
            }
        }

        return $recipes;
    }

    private function insertIngredient(Connection $connection, string $recipeId, int $position, Ingredient $ingredient): void
    {
        $content = $ingredient->content();
        $connection->insert(
            'recipe_ingredient',
            [
                'id' => BinaryUuid::toDatabase($ingredient->id()->value()),
                'recipe_id' => $recipeId,
                'type' => $content instanceof ProductIngredient ? self::PRODUCT : self::FREE_TEXT,
                'text' => $content instanceof FreeTextIngredient ? $content->text->value() : null,
                'product_id' => $content instanceof ProductIngredient ? BinaryUuid::toDatabase($content->productId->value()) : null,
                'quantity' => $ingredient->quantity()->value(),
                'position' => $position,
            ],
            [
                'id' => ParameterType::BINARY,
                'recipe_id' => ParameterType::BINARY,
                'product_id' => ParameterType::BINARY,
                'quantity' => ParameterType::INTEGER,
                'position' => ParameterType::INTEGER,
            ],
        );
    }

    private function findOneWhere(string $condition, string $value, ParameterType $type): ?Recipe
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, owner_id, share_token, name, version, created_at, updated_at FROM recipe WHERE '.$condition,
            [$value],
            [$type],
        );
        if (false === $row) {
            return null;
        }

        $id = DbalValue::string($row['id']);

        return Recipe::reconstitute(
            RecipeId::fromString(BinaryUuid::fromDatabase($id)),
            UserId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['owner_id']))),
            RecipeName::fromString(DbalValue::string($row['name'])),
            ShareToken::fromString(DbalValue::string($row['share_token'])),
            $this->recipientsOf($id),
            $this->ingredientsOf($id),
            $this->linkedListsOf($id),
            DbalDateTime::fromDatabase(DbalValue::string($row['created_at'])),
            DbalDateTime::fromDatabase(DbalValue::string($row['updated_at'])),
            DbalValue::int($row['version']),
        );
    }

    /**
     * @return list<Recipient>
     */
    private function recipientsOf(string $recipeId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT user_id, joined_at FROM recipe_recipient WHERE recipe_id = ? ORDER BY joined_at, user_id',
            [$recipeId],
            [ParameterType::BINARY],
        );

        return array_map(
            static fn (array $row): Recipient => new Recipient(
                UserId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['user_id']))),
                DbalDateTime::fromDatabase(DbalValue::string($row['joined_at'])),
            ),
            $rows,
        );
    }

    /**
     * @return list<Ingredient>
     */
    private function ingredientsOf(string $recipeId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, type, text, product_id, quantity FROM recipe_ingredient WHERE recipe_id = ? ORDER BY position',
            [$recipeId],
            [ParameterType::BINARY],
        );

        return array_map(
            static fn (array $row): Ingredient => Ingredient::of(
                IngredientId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['id']))),
                self::PRODUCT === $row['type']
                    ? new ProductIngredient(ProductId::fromString(BinaryUuid::fromDatabase(DbalValue::string($row['product_id']))))
                    : new FreeTextIngredient(IngredientText::fromString(DbalValue::string($row['text']))),
                IngredientQuantity::of(DbalValue::int($row['quantity'])),
            ),
            $rows,
        );
    }

    /**
     * @return list<ListId>
     */
    private function linkedListsOf(string $recipeId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT list_id FROM recipe_list WHERE recipe_id = ? ORDER BY position',
            [$recipeId],
            [ParameterType::BINARY],
        );

        return array_map(static fn (mixed $id): ListId => ListId::fromString(BinaryUuid::fromDatabase(DbalValue::string($id))), $ids);
    }
}
