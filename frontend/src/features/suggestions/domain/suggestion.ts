/** The types a user can choose (PD-204); `null` everywhere means "Sin tipo" (PD-207). */
export type SuggestionType = 'feature' | 'change' | 'bug';

export const suggestionTypes: readonly SuggestionType[] = ['feature', 'change', 'bug'];

/** The issue's state on GitHub; `unknown` when GitHub did not answer (PD-211). */
export type IssueStatus = 'open' | 'closed' | 'unknown';

/** Where the issue AI's rewrite stands (PD-225); a rewrite running too long already reads as failed. */
export type RewriteStatus = 'rewriting' | 'rewritten' | 'failed';

export const rewriteStatuses: readonly RewriteStatus[] = ['rewriting', 'rewritten', 'failed'];

/** The admin filter (PD-212). */
export type IssueState = 'open' | 'closed';

/** One of the user's own suggestions, as "Mis sugerencias" shows it (PD-211). */
export interface MySuggestion {
  id: string;
  title: string;
  type: SuggestionType | null;
  createdAt: Date;
  issueNumber: number;
  issueUrl: string;
  status: IssueStatus;
  rewriteStatus: RewriteStatus;
}

/** A suggestion issue of the repository, opened from the app or by hand on GitHub (PD-212). */
export interface SuggestionIssue {
  number: number;
  title: string;
  type: SuggestionType | null;
  status: IssueState;
  createdAt: Date;
  issueUrl: string;
  /** The username of whoever sent it from the app; `null` for an issue opened on GitHub. */
  author: string | null;
  /** The suggestion of an issue sent from the app; `null` for one opened on GitHub (PD-226). */
  suggestionId: string | null;
  rewriteStatus: RewriteStatus | null;
}

export interface SuggestionIssuePage {
  items: SuggestionIssue[];
  hasMore: boolean;
}

export interface SubmittedSuggestion {
  id: string;
  issueUrl: string;
}

export const MIN_SUGGESTION_LENGTH = 10;
export const MAX_SUGGESTION_LENGTH = 5000;

/** Characters as the server counts them: code points, so an emoji is one (PD-209). */
export function suggestionLength(text: string): number {
  return Array.from(text).length;
}

/** 10 to 5000 characters after trimming (PD-209, PD-217). */
export function canSendSuggestion(text: string): boolean {
  const length = suggestionLength(text.trim());
  return length >= MIN_SUGGESTION_LENGTH && length <= MAX_SUGGESTION_LENGTH;
}

/** A transcription is appended after a space, and the result is cut at 5000 characters (PD-209). */
export function appendTranscription(text: string, transcription: string): string {
  const added = transcription.trim();
  if (added === '') {
    return text;
  }
  const joined = text.trim() === '' ? added : `${text.trimEnd()} ${added}`;
  return Array.from(joined).slice(0, MAX_SUGGESTION_LENGTH).join('');
}

/** "Reintentar" shows on an active suggestion whose rewrite failed (PD-226). */
export function canRetryRewrite(status: IssueStatus, rewriteStatus: RewriteStatus | null): boolean {
  return status === 'open' && rewriteStatus === 'failed';
}

/** How often a listing with a rewriting suggestion is read again (PD-232). */
export const REWRITE_POLL_INTERVAL_MS = 30_000;

/**
 * The listings poll while a suggestion they show is rewriting, and only when the issue AI is
 * configured, since its statuses are not shown otherwise (PD-227, PD-232).
 */
export function rewritePollInterval(
  statuses: readonly (RewriteStatus | null)[],
  issueRewrite: boolean,
): number | false {
  return issueRewrite && statuses.includes('rewriting') ? REWRITE_POLL_INTERVAL_MS : false;
}

/** "m:ss", for the recording timer. */
export function formatRecordingTime(seconds: number): string {
  const minutes = Math.floor(seconds / 60);
  return `${String(minutes)}:${String(seconds % 60).padStart(2, '0')}`;
}

const day = new Intl.DateTimeFormat('es-ES', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  timeZone: 'Europe/Madrid',
});

/** The day a suggestion was sent, in Madrid: "11/12/2026". */
export function formatSuggestionDate(date: Date): string {
  return day.format(date);
}
