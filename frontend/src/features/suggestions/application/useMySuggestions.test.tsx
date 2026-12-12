import { act, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { renderHookWithSuggestions } from '@/test/renderHookWithSuggestions';

import { REWRITE_POLL_INTERVAL_MS } from '../domain/suggestion';
import { useMySuggestions } from './useMySuggestions';

describe('useMySuggestions polling (PD-232)', () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  async function readAfterOnePollInterval(
    issueRewrite: boolean,
    rewriteStatus: 'rewriting' | 'failed',
  ) {
    const suggestions = new FakeSuggestionsApi();
    await suggestions.submit('La búsqueda falla con tildes', null);
    const [issue] = suggestions.issues;
    if (issue !== undefined) {
      issue.rewriteStatus = rewriteStatus;
    }
    const { result } = renderHookWithSuggestions(() => useMySuggestions(issueRewrite), suggestions);
    await waitFor(() => {
      expect(result.current.status).toBe('success');
    });
    await act(async () => {
      await vi.advanceTimersByTimeAsync(REWRITE_POLL_INTERVAL_MS);
    });
    return suggestions.mineCalls;
  }

  it('reads the list again after 30 seconds while a suggestion is rewriting', async () => {
    expect(await readAfterOnePollInterval(true, 'rewriting')).toBe(2);
  });

  it('does not read it again when nothing is rewriting', async () => {
    expect(await readAfterOnePollInterval(true, 'failed')).toBe(1);
  });

  it('does not read it again without the issue AI (PD-227)', async () => {
    expect(await readAfterOnePollInterval(false, 'rewriting')).toBe(1);
  });
});
