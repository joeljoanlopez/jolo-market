import { useMutation, useQueryClient } from '@tanstack/react-query';

import type { SuggestionType } from '../domain/suggestion';
import { suggestionKeys } from './queryKeys';
import { useSuggestionsApi } from './suggestionsApiContext';

export interface SuggestionSubmission {
  /** `onSent` gets the URL of the new issue. */
  submit: (text: string, type: SuggestionType | null, onSent: (issueUrl: string) => void) => void;
  pending: boolean;
  /** Whatever went wrong, the suggestion was not stored (PD-208). */
  failed: boolean;
  reset: () => void;
}

/** Sends a suggestion, which opens its issue at once (PD-204, PD-214). */
export function useSubmitSuggestion(): SuggestionSubmission {
  const api = useSuggestionsApi();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: ({ text, type }: { text: string; type: SuggestionType | null }) =>
      api.submit(text, type),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: suggestionKeys.all }),
  });

  return {
    submit: (text, type, onSent) => {
      mutation.mutate(
        { text, type },
        {
          onSuccess: (submitted) => {
            onSent(submitted.issueUrl);
          },
        },
      );
    },
    pending: mutation.isPending,
    failed: mutation.isError,
    reset: mutation.reset,
  };
}
