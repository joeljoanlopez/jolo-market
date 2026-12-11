import { useQuery } from '@tanstack/react-query';

import type { MySuggestion } from '../domain/suggestion';
import { suggestionKeys } from './queryKeys';
import { useSuggestionsApi } from './suggestionsApiContext';

export type MySuggestionsState =
  | { status: 'loading' }
  | { status: 'error'; retry: () => void }
  | { status: 'success'; suggestions: MySuggestion[] };

/** The user's suggestions, with the status read live from GitHub on each visit (PD-211). */
export function useMySuggestions(): MySuggestionsState {
  const api = useSuggestionsApi();
  const query = useQuery({
    queryKey: suggestionKeys.mine,
    queryFn: ({ signal }) => api.mine({ signal }),
  });

  if (query.isPending) {
    return { status: 'loading' };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'success', suggestions: query.data };
}
