<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Api;

use App\Suggestions\Application\GetMySuggestions\GetMySuggestionsHandler;
use App\Suggestions\Application\GetMySuggestions\GetMySuggestionsQuery;
use App\Suggestions\Application\GetMySuggestions\MySuggestionView;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionCommand;
use App\Suggestions\Application\SubmitSuggestion\SubmitSuggestionHandler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Sending a suggestion and "Mis sugerencias" (PD-204, PD-211). GitHub failing is a 502 (PD-208).
 */
#[AsController]
final readonly class SuggestionsController
{
    public function __construct(
        private SubmitSuggestionHandler $submit,
        private GetMySuggestionsHandler $mine,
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
        ], ($this->mine)(new GetMySuggestionsQuery($actor->getUserIdentifier())))]);
    }
}
