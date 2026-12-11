import {
  useMutation,
  useQueryClient,
  type InfiniteData,
  type QueryClient,
} from '@tanstack/react-query';
import { useState } from 'react';

import type { MySuggestion, SuggestionIssuePage } from '../domain/suggestion';
import { suggestionKeys } from './queryKeys';
import { useSuggestionsApi } from './suggestionsApiContext';

export interface RetryRewrite {
  retry: (suggestionId: string) => void;
  /** The suggestions whose retry is being sent: they already show as rewriting. */
  retrying: readonly string[];
  /** The last retry could not be queued; its button stays (PD-230). */
  failed: boolean;
}

/**
 * "Reintentar" (PD-226): asks the issue AI again. The suggestion shows as rewriting at once, in
 * "Mis sugerencias" and in the admin listing, and both are read again.
 */
export function useRetryRewrite(): RetryRewrite {
  const api = useSuggestionsApi();
  const queryClient = useQueryClient();
  const [retrying, setRetrying] = useState<readonly string[]>([]);
  const mutation = useMutation({
    mutationFn: (suggestionId: string) => api.retry(suggestionId),
    onMutate: (suggestionId) => {
      setRetrying((current) => [...current, suggestionId]);
    },
    onSuccess: (_, suggestionId) => {
      markRewriting(queryClient, suggestionId);
    },
    onSettled: (_, __, suggestionId) => {
      setRetrying((current) => current.filter((id) => id !== suggestionId));
      return queryClient.invalidateQueries({ queryKey: suggestionKeys.all });
    },
  });

  return {
    retry: (suggestionId) => {
      mutation.mutate(suggestionId);
    },
    retrying,
    failed: mutation.isError,
  };
}

function markRewriting(queryClient: QueryClient, suggestionId: string): void {
  queryClient.setQueryData<MySuggestion[]>(suggestionKeys.mine, (mine) =>
    mine?.map((suggestion) =>
      suggestion.id === suggestionId ? { ...suggestion, rewriteStatus: 'rewriting' } : suggestion,
    ),
  );
  queryClient.setQueriesData<InfiniteData<SuggestionIssuePage>>(
    { queryKey: suggestionKeys.issuesOfEveryState },
    (data) =>
      data === undefined
        ? undefined
        : {
            ...data,
            pages: data.pages.map((page) => ({
              ...page,
              items: page.items.map((issue) =>
                issue.suggestionId === suggestionId
                  ? { ...issue, rewriteStatus: 'rewriting' }
                  : issue,
              ),
            })),
          },
  );
}
