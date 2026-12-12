<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Api;

use App\Shared\Infrastructure\Http\InvalidQueryParameter;
use App\Suggestions\Application\GetAllSuggestions\GetAllSuggestionsHandler;
use App\Suggestions\Application\GetAllSuggestions\GetAllSuggestionsQuery;
use App\Suggestions\Application\GetAllSuggestions\SuggestionIssueView;
use App\Suggestions\Application\IssueTrackerUnavailable;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Every suggestion, read live from GitHub, for admins (PD-212); anyone else gets 404 (PD-15).
 */
#[AsController]
final readonly class AdminSuggestionsController
{
    public function __construct(private GetAllSuggestionsHandler $all)
    {
    }

    #[Route('/api/admin/suggestions', name: 'api_admin_suggestions', methods: ['GET'])]
    public function __invoke(#[CurrentUser] UserInterface $actor, Request $request): JsonResponse
    {
        try {
            $view = ($this->all)(new GetAllSuggestionsQuery($actor->getUserIdentifier(), $request->query->getString('state', 'open'), self::page($request)));
        } catch (IssueTrackerUnavailable $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'GitHub failed.', $exception);
        }

        return new JsonResponse([
            'items' => array_map(static fn (SuggestionIssueView $issue): array => [
                'number' => $issue->number,
                'title' => $issue->title,
                'type' => $issue->type,
                'status' => $issue->status,
                'createdAt' => $issue->createdAt,
                'issueUrl' => $issue->issueUrl,
                'author' => $issue->author,
                'suggestionId' => $issue->suggestionId,
                'rewriteStatus' => $issue->rewriteStatus,
            ], $view->items),
            'hasMore' => $view->hasMore,
        ]);
    }

    private static function page(Request $request): int
    {
        $page = $request->query->getString('page', '1');

        return 1 === preg_match('/^-?\d{1,9}$/', $page) ? (int) $page : throw InvalidQueryParameter::notAnInteger('page', $page);
    }
}
