import type { SuggestionsApi } from '@/features/suggestions/application/SuggestionsApi';
import type {
  IssueState,
  IssueStatus,
  MySuggestion,
  RewriteStatus,
  SubmittedSuggestion,
  SuggestionIssue,
  SuggestionIssuePage,
  SuggestionType,
} from '@/features/suggestions/domain/suggestion';
import { ServerError } from '@/shared/http/errors';

const PAGE_SIZE = 30;
const REPOSITORY = 'https://github.com/acme/market/issues';

/** An issue of the fake repository; `author` is set when the app opened it. */
export interface StoredIssue {
  number: number;
  title: string;
  type: SuggestionType | null;
  status: IssueState;
  createdAt: Date;
  author: { id: string; username: string } | null;
  /** The rewrite of an issue the app opened (PD-225); `null` for one opened by hand. */
  rewriteStatus: RewriteStatus | null;
}

export function badGateway(): ServerError {
  return new ServerError({ type: 'about:blank', title: 'Bad Gateway', status: 502 });
}

/**
 * In-memory suggestions API: a fake GitHub repository whose issues the app opens, plus issues
 * opened "by hand". `submit` opens the plain issue of PD-207 for `actor`.
 */
export class FakeSuggestionsApi implements SuggestionsApi {
  actor = { id: 'user-maria', username: 'maria' };
  issues: StoredIssue[] = [];
  /** When set, the matching call rejects with it. */
  submitError: Error | null = null;
  transcribeError: Error | null = null;
  mineError: Error | null = null;
  allError: Error | null = null;
  retryError: Error | null = null;
  /** Every suggestion retried, in order (PD-226). */
  readonly retried: string[] = [];
  /** When true, "Mis sugerencias" comes back without status, as when GitHub fails (PD-211). */
  statusUnknown = false;
  /** What the transcription AI hears. */
  transcription = 'Quiero poder compartir listas';
  /** Every audio uploaded, in order. */
  readonly transcribed: Blob[] = [];
  /** Every submit, in order. */
  readonly submitted: { text: string; type: SuggestionType | null }[] = [];
  /** How many times "Mis sugerencias" was read. */
  mineCalls = 0;
  /** Every admin page asked for, in order. */
  readonly pagesRequested: { state: IssueState; page: number }[] = [];
  private clock = new Date('2026-12-11T10:00:00Z').getTime();

  /** An issue opened on GitHub, outside the app (PD-212). */
  openByHand(title: string, overrides: Partial<StoredIssue> = {}): StoredIssue {
    const issue: StoredIssue = {
      number: this.nextNumber(),
      title,
      type: null,
      status: 'open',
      createdAt: this.tick(),
      author: null,
      rewriteStatus: null,
      ...overrides,
    };
    this.issues.push(issue);
    return issue;
  }

  submit(text: string, type: SuggestionType | null): Promise<SubmittedSuggestion> {
    if (this.submitError !== null) {
      return Promise.reject(this.submitError);
    }
    this.submitted.push({ text, type });
    const issue = this.openByHand(Array.from(text.trim()).slice(0, 80).join(''), {
      type,
      author: this.actor,
      rewriteStatus: 'rewriting',
    });
    return Promise.resolve({ id: idOf(issue), issueUrl: urlOf(issue) });
  }

  transcribe(audio: Blob): Promise<string> {
    this.transcribed.push(audio);
    return this.transcribeError === null
      ? Promise.resolve(this.transcription)
      : Promise.reject(this.transcribeError);
  }

  mine(): Promise<MySuggestion[]> {
    this.mineCalls += 1;
    if (this.mineError !== null) {
      return Promise.reject(this.mineError);
    }
    return Promise.resolve(
      this.newestFirst()
        .filter((issue) => issue.author?.id === this.actor.id)
        .map((issue) => ({
          id: idOf(issue),
          title: issue.title,
          type: issue.type,
          createdAt: issue.createdAt,
          issueNumber: issue.number,
          issueUrl: urlOf(issue),
          status: this.statusUnknown ? ('unknown' satisfies IssueStatus) : issue.status,
          rewriteStatus: issue.rewriteStatus ?? 'failed',
        })),
    );
  }

  all(state: IssueState, page: number): Promise<SuggestionIssuePage> {
    this.pagesRequested.push({ state, page });
    if (this.allError !== null) {
      return Promise.reject(this.allError);
    }
    const matching = this.newestFirst().filter((issue) => issue.status === state);
    const items: SuggestionIssue[] = matching
      .slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE)
      .map((issue) => ({
        number: issue.number,
        title: issue.title,
        type: issue.type,
        status: issue.status,
        createdAt: issue.createdAt,
        issueUrl: urlOf(issue),
        author: issue.author?.username ?? null,
        suggestionId: issue.author === null ? null : idOf(issue),
        rewriteStatus: issue.author === null ? null : (issue.rewriteStatus ?? 'failed'),
      }));
    return Promise.resolve({ items, hasMore: matching.length > page * PAGE_SIZE });
  }

  /** The issue AI is asked again: the suggestion is rewriting (PD-226). */
  retry(suggestionId: string): Promise<void> {
    if (this.retryError !== null) {
      return Promise.reject(this.retryError);
    }
    this.retried.push(suggestionId);
    const issue = this.issues.find((stored) => idOf(stored) === suggestionId);
    if (issue !== undefined) {
      issue.rewriteStatus = 'rewriting';
    }
    return Promise.resolve();
  }

  private newestFirst(): StoredIssue[] {
    return [...this.issues].sort((a, b) => b.createdAt.getTime() - a.createdAt.getTime());
  }

  private nextNumber(): number {
    return Math.max(0, ...this.issues.map((issue) => issue.number)) + 1;
  }

  private tick(): Date {
    this.clock += 60_000;
    return new Date(this.clock);
  }
}

function urlOf(issue: StoredIssue): string {
  return `${REPOSITORY}/${String(issue.number)}`;
}

function idOf(issue: StoredIssue): string {
  return `suggestion-${String(issue.number)}`;
}
