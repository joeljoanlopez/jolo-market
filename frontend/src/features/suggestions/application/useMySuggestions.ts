import { useQuery } from '@tanstack/react-query';

import { rewritePollInterval, type MySuggestion } from '../domain/suggestion';
import { suggestionKeys } from './queryKeys';
import { useSuggestionsApi } from './suggestionsApiContext';

export type MySuggestionsState =
  | { status: 'loading' }
  | { status: 'error'; retry: () => void }
  | { status: 'success'; suggestions: MySuggestion[] };

/**
 * The user's suggestions, with the status read live from GitHub on each visit (PD-211). With the
 * issue AI, they are read again every 30 seconds while one is rewriting (PD-232).
 */
export function useMySuggestions(issueRewrite: boolean): MySuggestionsState {
  const api = useSuggestionsApi();
  const query = useQuery({
    queryKey: suggestionKeys.mine,
    queryFn: ({ signal }) => api.mine({ signal }),
    refetchInterval: (current) =>
      rewritePollInterval(
        (current.state.data ?? []).map((suggestion) => suggestion.rewriteStatus),
        issueRewrite,
      ),
  });

  if (query.isPending) {
    return { status: 'loading' };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'success', suggestions: query.data };
}
