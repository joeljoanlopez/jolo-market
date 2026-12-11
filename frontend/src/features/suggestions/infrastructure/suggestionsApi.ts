import { UnexpectedResponseError } from '@/shared/http/errors';
import type { HttpClient } from '@/shared/http/httpClient';

import type { SuggestionsApi } from '../application/SuggestionsApi';
import {
  suggestionTypes,
  type IssueState,
  type IssueStatus,
  type MySuggestion,
  rewriteStatuses,
  type SuggestionIssue,
  type SuggestionType,
} from '../domain/suggestion';

/** Suggestions API client (docs/architecture.md#http-api-draft, E25). */
export function createSuggestionsApi(http: HttpClient): SuggestionsApi {
  return {
    async submit(text, type) {
      const json = object(await http.post('/api/suggestions', { text, type }), 'submitted');
      return { id: string(json.id, 'submitted.id'), issueUrl: string(json.issueUrl, 'issueUrl') };
    },

    async transcribe(audio) {
      const form = new FormData();
      const type = mimeTypeOf(audio);
      form.append('audio', new File([audio], `voice-note.${extensionOf(type)}`, { type }));
      const json = object(await http.postForm('/api/suggestions/transcriptions', form), 'text');
      return string(json.text, 'transcription.text');
    },

    async mine(options) {
      const json = object(await http.get('/api/suggestions', options), 'suggestions');
      return array(json.items, 'suggestions.items').map(toMySuggestion);
    },

    async retry(suggestionId) {
      await http.post(`/api/suggestions/${encodeURIComponent(suggestionId)}/retry`);
    },

    async all(state, page, options) {
      const query = new URLSearchParams({ state, page: String(page) });
      const json = object(await http.get(`/api/admin/suggestions?${query}`, options), 'page');
      return {
        items: array(json.items, 'page.items').map(toSuggestionIssue),
        hasMore: boolean(json.hasMore, 'page.hasMore'),
      };
    },
  };
}

/** MediaRecorder types carry codecs ("audio/webm;codecs=opus"); the server wants the bare type. */
function mimeTypeOf(audio: Blob): string {
  const type = audio.type.split(';')[0]?.trim() ?? '';
  return type.startsWith('audio/') ? type : 'audio/webm';
}

const extensions: Record<string, string> = {
  'audio/webm': 'webm',
  'audio/ogg': 'ogg',
  'audio/mp4': 'm4a',
  'audio/mpeg': 'mp3',
  'audio/wav': 'wav',
};

function extensionOf(type: string): string {
  return extensions[type] ?? 'webm';
}

function toMySuggestion(value: unknown): MySuggestion {
  const json = object(value, 'suggestion');
  return {
    id: string(json.id, 'suggestion.id'),
    title: string(json.title, 'suggestion.title'),
    type: suggestionType(json.type, 'suggestion.type'),
    createdAt: date(json.createdAt, 'suggestion.createdAt'),
    issueNumber: number(json.issueNumber, 'suggestion.issueNumber'),
    issueUrl: string(json.issueUrl, 'suggestion.issueUrl'),
    status: oneOf<IssueStatus>(json.status, ['open', 'closed', 'unknown'], 'suggestion.status'),
    rewriteStatus: oneOf(json.rewriteStatus, rewriteStatuses, 'suggestion.rewriteStatus'),
  };
}

function toSuggestionIssue(value: unknown): SuggestionIssue {
  const json = object(value, 'issue');
  return {
    number: number(json.number, 'issue.number'),
    title: string(json.title, 'issue.title'),
    type: suggestionType(json.type, 'issue.type'),
    status: oneOf<IssueState>(json.status, ['open', 'closed'], 'issue.status'),
    createdAt: date(json.createdAt, 'issue.createdAt'),
    issueUrl: string(json.issueUrl, 'issue.issueUrl'),
    author: json.author === null ? null : string(json.author, 'issue.author'),
    suggestionId:
      json.suggestionId === null ? null : string(json.suggestionId, 'issue.suggestionId'),
    rewriteStatus:
      json.rewriteStatus === null
        ? null
        : oneOf(json.rewriteStatus, rewriteStatuses, 'issue.rewriteStatus'),
  };
}

function suggestionType(value: unknown, field: string): SuggestionType | null {
  return value === null ? null : oneOf(value, suggestionTypes, field);
}

function oneOf<T extends string>(value: unknown, options: readonly T[], field: string): T {
  const match = options.find((option) => option === value);
  if (match === undefined) {
    throw unexpected(field, value);
  }
  return match;
}

function object(value: unknown, field: string): Record<string, unknown> {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    throw unexpected(field, value);
  }
  return value as Record<string, unknown>;
}

function array(value: unknown, field: string): unknown[] {
  if (!Array.isArray(value)) {
    throw unexpected(field, value);
  }
  return value;
}

function string(value: unknown, field: string): string {
  if (typeof value !== 'string') {
    throw unexpected(field, value);
  }
  return value;
}

function number(value: unknown, field: string): number {
  if (typeof value !== 'number' || !Number.isInteger(value)) {
    throw unexpected(field, value);
  }
  return value;
}

function boolean(value: unknown, field: string): boolean {
  if (typeof value !== 'boolean') {
    throw unexpected(field, value);
  }
  return value;
}

function date(value: unknown, field: string): Date {
  const parsed = typeof value === 'string' ? new Date(value) : null;
  if (parsed === null || Number.isNaN(parsed.getTime())) {
    throw unexpected(field, value);
  }
  return parsed;
}

function unexpected(field: string, value: unknown): UnexpectedResponseError {
  const shown = value === undefined ? 'missing' : JSON.stringify(value);
  return new UnexpectedResponseError(`Unexpected suggestions response: ${field} is ${shown}.`);
}
