import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria, withSuggestions } from '@/test/FakeAuthGateway';
import { badGateway, FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { renderApp } from '@/test/renderApp';

const rewrite = es.suggestions.rewrite;

async function failedSuggestion(): Promise<FakeSuggestionsApi> {
  const suggestions = new FakeSuggestionsApi();
  const { id } = await suggestions.submit('La búsqueda falla con tildes', null);
  const issue = suggestions.issues.find((stored) => `suggestion-${String(stored.number)}` === id);
  if (issue !== undefined) {
    issue.rewriteStatus = 'failed';
  }
  return suggestions;
}

function renderPage(suggestions: FakeSuggestionsApi, { issueRewrite = true } = {}) {
  renderApp('/suggestions', {
    auth: FakeAuthGateway.loggedInAs(withSuggestions(maria, { issueRewrite })),
    suggestions,
  });
}

async function row() {
  const list = await screen.findByRole('list', { name: es.suggestions.mine.title });
  const [first] = within(list).getAllByRole('listitem');
  if (first === undefined) {
    throw new Error('No suggestion listed.');
  }
  return first;
}

describe('SuggestionsPageContainer: Reintentar (PD-226)', () => {
  it('retries a failed suggestion and shows "Reescribiendo…" instead of the button', async () => {
    const suggestions = await failedSuggestion();
    renderPage(suggestions);

    await userEvent.click(within(await row()).getByRole('button', { name: rewrite.retry }));

    expect(await within(await row()).findByText(rewrite.rewriting)).toBeInTheDocument();
    expect(suggestions.retried).toEqual(['suggestion-1']);
    await waitFor(async () => {
      expect(within(await row()).queryByRole('button', { name: rewrite.retry })).toBeNull();
    });
  });

  it('keeps the button and says so when the retry fails (PD-230)', async () => {
    const suggestions = await failedSuggestion();
    suggestions.retryError = badGateway();
    renderPage(suggestions);

    await userEvent.click(within(await row()).getByRole('button', { name: rewrite.retry }));

    expect(await screen.findByRole('alert')).toHaveTextContent(rewrite.failed);
    expect(within(await row()).getByRole('button', { name: rewrite.retry })).toBeInTheDocument();
  });

  it('shows no button without the issue AI (PD-227)', async () => {
    const suggestions = await failedSuggestion();
    renderPage(suggestions, { issueRewrite: false });

    expect(within(await row()).queryByRole('button', { name: rewrite.retry })).toBeNull();
  });
});
