/** TanStack Query keys of suggestions; sending one reloads everything under `all`. */
export const suggestionKeys = {
  all: ['suggestions'] as const,
  mine: ['suggestions', 'mine'] as const,
  issuesOfEveryState: ['suggestions', 'issues'] as const,
  issues: (state: string) => ['suggestions', 'issues', state] as const,
};
