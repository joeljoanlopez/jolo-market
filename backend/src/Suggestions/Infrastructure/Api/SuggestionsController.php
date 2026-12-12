<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Api;

use App\Suggestions\Application\GetMySuggestions\GetMySuggestionsHandler;
use App\Suggestions\Application\GetMySuggestions\GetMySuggestionsQuery;
use App\Suggestions\Application\GetMySuggestions\MySuggestionView;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\RetryRewrite\RetrySuggestionIssueRewriteCommand;
use App\Suggestions\Application\RetryRewrite\RetrySuggestionIssueRewriteHandler;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionCommand;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionHandler;
use App\Suggestions\Application\SuggestionIssueQueueUnavailable;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Sending a suggestion, "Mis sugerencias" (PD-204, PD-211) and "Reintentar" (PD-226). GitHub failing is a 502 (PD-208),
 * and so is a retry that cannot be queued (PD-230).
 */
#[AsController]
final readonly class SuggestionsController
{
    public function __construct(
        private SubmitSuggestionHandler $submit,
        private GetMySuggestionsHandler $mine,
        private RetrySuggestionIssueRewriteHandler $retry,
    ) {
    }

    #[Route('/api/suggestions', name: 'api_suggestions_submit', methods: ['POST'])]
    public function submit(#[CurrentUser] UserInterface $actor, Request $request): JsonResponse
    {
        $body = SuggestionRequestBody::of($request);
        try {
            $submitted = ($this->submit)(new SubmitSuggestionCommand($actor->getUserIdentifier(), $body->text(), $body->type()));
        } catch (IssueTrackerUnavailable $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'GitHub failed.', $exception);
        }

        return new JsonResponse(['id' => $submitted->id, 'issueUrl' => $submitted->issueUrl], Response::HTTP_CREATED);
    }

    #[Route('/api/suggestions', name: 'api_suggestions_mine', methods: ['GET'])]
    public function mine(#[CurrentUser] UserInterface $actor): JsonResponse
    {
        return new JsonResponse(['items' => array_map(static fn (MySuggestionView $suggestion): array => [
            'id' => $suggestion->id,
            'title' => $suggestion->title,
            'type' => $suggestion->type,
            'createdAt' => $suggestion->createdAt,
            'issueNumber' => $suggestion->issueNumber,
            'issueUrl' => $suggestion->issueUrl,
            'status' => $suggestion->status,
            'rewriteStatus' => $suggestion->rewriteStatus,
        ], ($this->mine)(new GetMySuggestionsQuery($actor->getUserIdentifier())))]);
    }

    #[Route('/api/suggestions/{id}/retry', name: 'api_suggestions_retry', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function retry(#[CurrentUser] UserInterface $actor, string $id): Response
    {
        try {
            ($this->retry)(new RetrySuggestionIssueRewriteCommand($actor->getUserIdentifier(), $id));
        } catch (IssueTrackerUnavailable $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'GitHub failed.', $exception);
        } catch (SuggestionIssueQueueUnavailable $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'The retry could not be queued.', $exception);
        }

        return new Response(null, Response::HTTP_ACCEPTED);
    }
}
