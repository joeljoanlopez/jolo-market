<?php

declare(strict_types=1);

namespace App\Tests\Functional\Recipes\Infrastructure\Api;

use App\Shared\Domain\ValueObject\UserId;
use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use App\ShoppingList\Domain\Model\ShoppingList;
use App\ShoppingList\Domain\Port\ShoppingListRepository;
use App\ShoppingList\Domain\ValueObject\ListName;
use App\ShoppingList\Domain\ValueObject\ShareToken;
use App\ShoppingList\Domain\ValueObject\ShoppingListId;
use App\Tests\Support\Identity\AuthenticatedApiClient;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class RecipesApiTestCase extends WebTestCase
{
    use AuthenticatedApiClient;

    protected const string WEEKLY = '0193aaaa-0000-7000-8000-000000000001';
    protected const string PARTY = '0193aaaa-0000-7000-8000-000000000002';
    protected const string UNKNOWN = '0193ffff-0000-7000-8000-000000000099';

    protected KernelBrowser $client;

    protected string $maria;
    protected string $joan;
    protected string $pedro;
    protected string $laia;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->db()->executeStatement('DELETE FROM recipe');
        $this->db()->executeStatement('DELETE FROM shopping_list');
        $this->db()->executeStatement('DELETE FROM price_snapshot');
        $this->db()->executeStatement('DELETE FROM product');
        $this->resetIdentity();

        $this->maria = $this->activeUser('maria')->id()->value();
        $this->joan = $this->activeUser('joan')->id()->value();
        $this->pedro = $this->activeUser('pedro')->id()->value();
        $this->laia = $this->activeUser('laia')->id()->value();
    }

    /**
     * Logs the client in as another user, from scratch.
     */
    protected function actAs(string $username): void
    {
        $this->client->getCookieJar()->clear();
        $this->logIn($username);
    }

    /**
     * Maria's "Compra semanal", which Pedro joined, and Joan's "Fiesta".
     */
    protected function storeLists(): void
    {
        $weekly = ShoppingList::create(ShoppingListId::fromString(self::WEEKLY), UserId::fromString($this->maria), ListName::fromString('Compra semanal'), ShareToken::fromString('weekly-token-0000000000001'), new \DateTimeImmutable());
        $weekly->join(UserId::fromString($this->pedro), new \DateTimeImmutable());
        $this->lists()->save($weekly);
        $party = ShoppingList::create(ShoppingListId::fromString(self::PARTY), UserId::fromString($this->joan), ListName::fromString('Fiesta'), ShareToken::fromString('party-token-00000000000001'), new \DateTimeImmutable());
        $this->lists()->save($party);
    }

    protected function storedList(string $id): ShoppingList
    {
        return $this->lists()->findById(ShoppingListId::fromString($id)) ?? self::fail('The list is not stored.');
    }

    /**
     * Creates a recipe as the logged-in user.
     */
    protected function createRecipe(string $name = 'Lentejas'): string
    {
        $this->send('POST', '/api/recipes', ['name' => $name]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'] ?? null;

        return \is_string($id) ? $id : self::fail('No recipe id.');
    }

    /**
     * Maria's recipe "Lentejas", followed by Joan through its link; the client is Maria again.
     */
    protected function sharedRecipe(): string
    {
        $this->actAs('maria');
        $recipeId = $this->createRecipe();
        $token = $this->recipeJson($recipeId)['shareToken'];
        self::assertIsString($token);
        $this->actAs('joan');
        $this->send('POST', '/api/recipes/join/'.$token);
        self::assertResponseIsSuccessful();
        $this->actAs('maria');

        return $recipeId;
    }

    /**
     * @return array<mixed>
     */
    protected function recipeJson(string $recipeId): array
    {
        $this->send('GET', '/api/recipes/'.$recipeId);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    protected function seedProduct(int $number, string $name, int $priceCents, bool $available = true, ?string $brand = null): string
    {
        $id = \sprintf('0191bbbb-0000-7000-8000-%012d', $number);
        $this->db()->insert('product', [
            'id' => BinaryUuid::toDatabase($id),
            'supermarket_id' => 'mercadona',
            'external_id' => (string) $number,
            'name' => $name,
            'brand' => $brand,
            'category' => null,
            'image_url' => null,
            'package_quantity' => null,
            'package_unit' => null,
            'price_cents' => $priceCents,
            'unit_price_cents' => null,
            'unit_price_unit' => null,
            'available' => $available,
            'last_seen_at' => '2026-11-08 06:00:00',
        ], ['id' => ParameterType::BINARY, 'available' => ParameterType::BOOLEAN]);

        return $id;
    }

    protected function markUnavailable(string $productId): void
    {
        $this->db()->update('product', ['available' => false], ['id' => BinaryUuid::toDatabase($productId)], ['available' => ParameterType::BOOLEAN, 'id' => ParameterType::BINARY]);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers
     */
    protected function send(string $method, string $uri, ?array $body = null, array $headers = []): void
    {
        $this->client->request(
            $method,
            $uri,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', ...$headers],
            content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<mixed>
     */
    protected function json(): array
    {
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    protected function assertProblem(int $status): void
    {
        self::assertResponseStatusCodeSame($status);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    private function lists(): ShoppingListRepository
    {
        $lists = self::getContainer()->get('test.shopping_list.repository');
        self::assertInstanceOf(ShoppingListRepository::class, $lists);

        return $lists;
    }

    private function db(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
