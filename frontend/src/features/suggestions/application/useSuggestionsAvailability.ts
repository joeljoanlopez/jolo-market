import { useCurrentUser } from '@/features/auth/application/useCurrentUser';

export interface SuggestionsAvailability {
  /** GitHub is configured: the menu entry, the pages and the admin view exist (PD-205). */
  suggestions: boolean;
  /** The transcription AI is configured too: the form has the microphone (PD-207). */
  voiceNotes: boolean;
  /** The issue AI is configured too: the rewrite status and "Reintentar" show (PD-227). */
  issueRewrite: boolean;
}

/** What the session says about suggestions; everything is off until it is known. */
export function useSuggestionsAvailability(): SuggestionsAvailability {
  const session = useCurrentUser();
  if (session.status !== 'authenticated') {
    return { suggestions: false, voiceNotes: false, issueRewrite: false };
  }
  return {
    suggestions: session.user.suggestionsEnabled,
    voiceNotes: session.user.suggestionsEnabled && session.user.voiceNotesEnabled,
    issueRewrite: session.user.suggestionsEnabled && session.user.issueRewriteEnabled,
  };
}
