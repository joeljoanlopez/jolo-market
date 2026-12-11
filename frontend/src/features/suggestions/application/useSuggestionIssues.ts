import { useInfiniteQuery } from '@tanstack/react-query';

import { rewritePollInterval, type IssueState, type SuggestionIssue } from '../domain/suggestion';
import { suggestionKeys } from './queryKeys';
import { useSuggestionsApi } from './suggestionsApiContext';

export type SuggestionIssuesState =
  | { status: 'loading' }
  | { status: 'error'; retry: () => void }
  | {
      status: 'success';
      issues: SuggestionIssue[];
      hasMore: boolean;
      loadingMore: boolean;
      /** The last "Más" failed; `loadMore` tries again. */
      loadMoreFailed: boolean;
      loadMore: () => void;
    };

/**
 * The repository's suggestion issues in `state`, read live from GitHub, 30 per page (PD-212). With
 * the issue AI, they are read again every 30 seconds while one is rewriting (PD-232).
 */
export function useSuggestionIssues(
  state: IssueState,
  issueRewrite: boolean,
): SuggestionIssuesState {
  const api = useSuggestionsApi();
  const query = useInfiniteQuery({
    queryKey: suggestionKeys.issues(state),
    queryFn: ({ pageParam, signal }) => api.all(state, pageParam, { signal }),
    initialPageParam: 1,
    getNextPageParam: (last, pages) => (last.hasMore ? pages.length + 1 : undefined),
    refetchInterval: (current) =>
      rewritePollInterval(
        (current.state.data?.pages ?? []).flatMap((page) =>
          page.items.map((issue) => issue.rewriteStatus),
        ),
        issueRewrite,
      ),
  });

  if (query.isPending) {
    return { status: 'loading' };
  }
  if (query.isError && !query.isFetchNextPageError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return {
    status: 'success',
    issues: query.data.pages.flatMap((page) => page.items),
    hasMore: query.hasNextPage,
    loadingMore: query.isFetchingNextPage,
    loadMoreFailed: query.isFetchNextPageError,
    loadMore: () => void query.fetchNextPage(),
  };
}
