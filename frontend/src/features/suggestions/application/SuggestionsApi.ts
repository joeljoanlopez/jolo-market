import type {
  IssueState,
  MySuggestion,
  SubmittedSuggestion,
  SuggestionIssuePage,
  SuggestionType,
} from '../domain/suggestion';

export interface CallOptions {
  signal?: AbortSignal;
}

/**
 * Port to the suggestions API, implemented in infrastructure/. Everything rejects with
 * `NotFoundError` while suggestions are not configured (PD-205), and with `ServerError` when
 * GitHub or the transcription AI fail (PD-207, PD-208).
 */
export interface SuggestionsApi {
  /** Opens the issue at once; `null` lets the issue AI decide the type (PD-204, PD-214). */
  submit(text: string, type: SuggestionType | null): Promise<SubmittedSuggestion>;
  /** Resolves with the text of a recorded voice note; the audio is not kept (PD-204). */
  transcribe(audio: Blob): Promise<string>;
  /** The user's own suggestions, newest first, with the live issue status (PD-211). */
  mine(options?: CallOptions): Promise<MySuggestion[]>;
  /**
   * Asks the issue AI again for an active, failed suggestion of the user, or any for an admin
   * (PD-226). Rejects with `ServerError` when it cannot be queued (PD-230).
   */
  retry(suggestionId: string): Promise<void>;
  /** Admins only: one page of 30 of the repository's suggestion issues (PD-212). */
  all(state: IssueState, page: number, options?: CallOptions): Promise<SuggestionIssuePage>;
}
