<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\Identity;

use App\Identity\Application\AdminActor;
use App\Identity\Application\UserDirectory\FindUsernamesHandler;
use App\Identity\Domain\Model\Role;
use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Infrastructure\Identity\IdentitySuggestionUserDirectory;
use App\Tests\Support\Identity\InMemoryUserRepository;
use App\Tests\Support\Identity\Users;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class IdentitySuggestionUserDirectoryTest extends KernelTestCase
{
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string ADMIN = '0192f3a4-7b1c-7d2e-8f30-000000000009';
    private const string UNKNOWN = '0192f3a4-7b1c-7d2e-8f30-000000000099';

    #[Test]
    public function it_reads_usernames_through_the_identity_query_api(): void
    {
        $directory = $this->directory();

        self::assertSame([self::MARIA => 'maria'], $directory->usernamesOf([UserId::fromString(self::MARIA), UserId::fromString(self::UNKNOWN)]));
        self::assertSame([], $directory->usernamesOf([]));
    }

    #[Test]
    public function only_an_active_admin_is_an_admin(): void
    {
        $directory = $this->directory();

        self::assertTrue($directory->isActiveAdmin(UserId::fromString(self::ADMIN)));
        self::assertFalse($directory->isActiveAdmin(UserId::fromString(self::MARIA)));
        self::assertFalse($directory->isActiveAdmin(UserId::fromString(self::UNKNOWN)));
    }

    #[Test]
    public function it_is_the_directory_the_application_gets(): void
    {
        self::assertInstanceOf(IdentitySuggestionUserDirectory::class, self::getContainer()->get('test.suggestions.user_directory'));
    }

    private function directory(): IdentitySuggestionUserDirectory
    {
        $users = new InMemoryUserRepository();
        $users->save(Users::active(self::MARIA, 'maria'));
        $users->save(Users::active(self::ADMIN, 'admin', Role::ADMIN));

        return new IdentitySuggestionUserDirectory(new FindUsernamesHandler($users), new AdminActor($users));
    }
}
