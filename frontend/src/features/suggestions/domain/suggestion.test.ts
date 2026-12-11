import { describe, expect, it } from 'vitest';

import {
  appendTranscription,
  canRetryRewrite,
  canSendSuggestion,
  formatRecordingTime,
  formatSuggestionDate,
  REWRITE_POLL_INTERVAL_MS,
  rewritePollInterval,
  MAX_SUGGESTION_LENGTH,
  suggestionLength,
} from './suggestion';

describe('canSendSuggestion', () => {
  it('needs at least 10 characters after trimming', () => {
    expect(canSendSuggestion('   123456789   ')).toBe(false);
    expect(canSendSuggestion('  1234567890  ')).toBe(true);
  });

  it('accepts at most 5000 characters after trimming', () => {
    expect(canSendSuggestion(` ${'a'.repeat(MAX_SUGGESTION_LENGTH)} `)).toBe(true);
    expect(canSendSuggestion('a'.repeat(MAX_SUGGESTION_LENGTH + 1))).toBe(false);
  });

  it('counts an emoji as one character, like the server', () => {
    expect(suggestionLength('👍 hola')).toBe(6);
    expect(canSendSuggestion('👍👍👍👍👍👍👍👍👍👍')).toBe(true);
  });
});

describe('appendTranscription', () => {
  it('uses the transcription when the field is empty', () => {
    expect(appendTranscription('  ', 'Hola mundo')).toBe('Hola mundo');
  });

  it('appends the transcription after a space', () => {
    expect(appendTranscription('Quiero', 'una lista nueva')).toBe('Quiero una lista nueva');
  });

  it('does not add a second space after one already typed', () => {
    expect(appendTranscription('Quiero ', 'una lista')).toBe('Quiero una lista');
  });

  it('cuts the result at 5000 characters', () => {
    const result = appendTranscription('a'.repeat(4998), 'bcdef');
    expect(result).toHaveLength(MAX_SUGGESTION_LENGTH);
    expect(result.endsWith('a b')).toBe(true);
  });

  it('keeps the text when the transcription is empty', () => {
    expect(appendTranscription('Quiero algo', '   ')).toBe('Quiero algo');
  });
});

describe('formatRecordingTime', () => {
  it('shows minutes and two-digit seconds', () => {
    expect(formatRecordingTime(0)).toBe('0:00');
    expect(formatRecordingTime(65)).toBe('1:05');
    expect(formatRecordingTime(180)).toBe('3:00');
  });
});

describe('formatSuggestionDate', () => {
  it('shows the day in Madrid', () => {
    expect(formatSuggestionDate(new Date('2026-12-11T23:30:00Z'))).toBe('12/12/2026');
  });
});

describe('canRetryRewrite', () => {
  it('is true for an active suggestion whose rewrite failed (PD-226)', () => {
    expect(canRetryRewrite('open', 'failed')).toBe(true);
  });

  it('is false for a closed issue or one whose status GitHub did not say', () => {
    expect(canRetryRewrite('closed', 'failed')).toBe(false);
    expect(canRetryRewrite('unknown', 'failed')).toBe(false);
  });

  it('is false while rewriting, once rewritten and without a stored suggestion', () => {
    expect(canRetryRewrite('open', 'rewriting')).toBe(false);
    expect(canRetryRewrite('open', 'rewritten')).toBe(false);
    expect(canRetryRewrite('open', null)).toBe(false);
  });
});

describe('rewritePollInterval', () => {
  it('reloads every 30 seconds while a suggestion is rewriting (PD-232)', () => {
    expect(REWRITE_POLL_INTERVAL_MS).toBe(30_000);
    expect(rewritePollInterval(['failed', 'rewriting'], true)).toBe(30_000);
  });

  it('does not reload when nothing is rewriting', () => {
    expect(rewritePollInterval(['failed', 'rewritten', null], true)).toBe(false);
    expect(rewritePollInterval([], true)).toBe(false);
  });

  it('does not reload without the issue AI, whose statuses are not shown (PD-227)', () => {
    expect(rewritePollInterval(['rewriting'], false)).toBe(false);
  });
});
