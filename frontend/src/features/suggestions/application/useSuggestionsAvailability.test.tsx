import { waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { FakeAuthGateway, maria, withSuggestions } from '@/test/FakeAuthGateway';
import { FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { renderHookWithSuggestions } from '@/test/renderHookWithSuggestions';

import { useSuggestionsAvailability } from './useSuggestionsAvailability';

function availabilityFor(auth: FakeAuthGateway) {
  return renderHookWithSuggestions(
    () => useSuggestionsAvailability(),
    new FakeSuggestionsApi(),
    auth,
  ).result;
}

describe('useSuggestionsAvailability', () => {
  it('is off while the session is not known yet and when GitHub is not configured', async () => {
    const result = availabilityFor(FakeAuthGateway.loggedInAs(maria));

    expect(result.current).toEqual({ suggestions: false, voiceNotes: false, issueRewrite: false });
    await waitFor(() => {
      expect(result.current).toEqual({
        suggestions: false,
        voiceNotes: false,
        issueRewrite: false,
      });
    });
  });

  it('reads both flags from the session (PD-205, PD-207)', async () => {
    const result = availabilityFor(
      FakeAuthGateway.loggedInAs(withSuggestions(maria, { voiceNotes: true })),
    );

    await waitFor(() => {
      expect(result.current).toEqual({ suggestions: true, voiceNotes: true, issueRewrite: false });
    });
  });

  it('has suggestions without voice notes when the transcription AI is missing', async () => {
    const result = availabilityFor(FakeAuthGateway.loggedInAs(withSuggestions(maria)));

    await waitFor(() => {
      expect(result.current).toEqual({ suggestions: true, voiceNotes: false, issueRewrite: false });
    });
  });

  it('has the issue rewrite when the session says so (PD-227)', async () => {
    const result = availabilityFor(
      FakeAuthGateway.loggedInAs(withSuggestions(maria, { issueRewrite: true })),
    );

    await waitFor(() => {
      expect(result.current).toEqual({ suggestions: true, voiceNotes: false, issueRewrite: true });
    });
  });
});
