<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\GitHub;

use App\Suggestions\Infrastructure\GitHub\GitHubIssueTracker;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class IssueTrackerWiringTest extends KernelTestCase
{
    #[Test]
    public function the_application_gets_github_which_is_not_configured_in_the_tests(): void
    {
        self::bootKernel();
        $tracker = self::getContainer()->get('test.suggestions.issue_tracker');

        self::assertInstanceOf(GitHubIssueTracker::class, $tracker);
        self::assertFalse($tracker->isConfigured());
    }
}
