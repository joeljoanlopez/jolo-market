import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria, withSuggestions } from '@/test/FakeAuthGateway';
import { NetworkError } from '@/shared/http/errors';
import { badGateway, FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { renderApp } from '@/test/renderApp';

const copy = es.suggestions.form;
const TEXT = 'Quiero compartir una lista por WhatsApp';

function renderPage(suggestions = new FakeSuggestionsApi()) {
  renderApp('/suggestions', {
    auth: FakeAuthGateway.loggedInAs(withSuggestions(maria)),
    suggestions,
  });
  return suggestions;
}

async function typeSuggestion(text = TEXT) {
  await userEvent.type(await screen.findByRole('textbox', { name: copy.text }), text);
}

describe('SuggestionsPageContainer: sending', () => {
  it('sends the text without a type, so the AI decides (PD-204)', async () => {
    const suggestions = renderPage();
    await typeSuggestion();

    await userEvent.click(screen.getByRole('button', { name: copy.submit }));

    await waitFor(() => {
      expect(suggestions.submitted).toEqual([{ text: TEXT, type: null }]);
    });
  });

  it('sends the chosen type', async () => {
    const suggestions = renderPage();
    await typeSuggestion();
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: copy.type }),
      copy.types.bug,
    );

    await userEvent.click(screen.getByRole('button', { name: copy.submit }));

    await waitFor(() => {
      expect(suggestions.submitted).toEqual([{ text: TEXT, type: 'bug' }]);
    });
  });

  it('clears the form and confirms with a link to the issue (PD-216)', async () => {
    renderPage();
    await typeSuggestion();
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: copy.type }),
      copy.types.bug,
    );

    await userEvent.click(screen.getByRole('button', { name: copy.submit }));

    expect(await screen.findByRole('status')).toHaveTextContent(copy.sent);
    expect(screen.getByRole('link', { name: copy.seeIssue })).toHaveAttribute(
      'href',
      'https://github.com/acme/market/issues/1',
    );
    expect(screen.getByRole('textbox', { name: copy.text })).toHaveValue('');
    expect(screen.getByRole('combobox', { name: copy.type })).toHaveDisplayValue(copy.types.ai);
  });

  it('drops the confirmation when the user starts a new suggestion (PD-216)', async () => {
    renderPage();
    await typeSuggestion();
    await userEvent.click(screen.getByRole('button', { name: copy.submit }));
    await screen.findByText(copy.sent);

    await typeSuggestion('O');

    expect(screen.queryByText(copy.sent)).not.toBeInTheDocument();
  });

  it('keeps the text and the type when GitHub fails (PD-208)', async () => {
    const suggestions = new FakeSuggestionsApi();
    suggestions.submitError = badGateway();
    renderPage(suggestions);
    await typeSuggestion();
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: copy.type }),
      copy.types.change,
    );

    await userEvent.click(screen.getByRole('button', { name: copy.submit }));

    expect(await screen.findByRole('alert')).toHaveTextContent(copy.failed);
    expect(screen.getByRole('textbox', { name: copy.text })).toHaveValue(TEXT);
    expect(screen.getByRole('combobox', { name: copy.type })).toHaveDisplayValue(copy.types.change);
  });
});

describe('SuggestionsPageContainer: Mis sugerencias (PD-211)', () => {
  const mine = es.suggestions.mine;

  async function listedTitles() {
    const list = await screen.findByRole('list', { name: mine.title });
    return within(list)
      .getAllByRole('listitem')
      .map((item) => within(item).getByRole('link').textContent);
  }

  it('lists only the user own suggestions, newest first', async () => {
    const suggestions = new FakeSuggestionsApi();
    await suggestions.submit('Primera sugerencia de maria', null);
    suggestions.openByHand('Abierta a mano en GitHub');
    await suggestions.submit('Segunda sugerencia de maria', 'bug');
    renderPage(suggestions);

    expect(await listedTitles()).toEqual([
      'Segunda sugerencia de maria',
      'Primera sugerencia de maria',
    ]);
  });

  it('says when there are none yet', async () => {
    renderPage();

    expect(await screen.findByText(mine.empty)).toBeInTheDocument();
  });

  it('shows a sent suggestion at once', async () => {
    renderPage();
    await screen.findByText(mine.empty);
    await typeSuggestion();

    await userEvent.click(screen.getByRole('button', { name: copy.submit }));

    expect(await listedTitles()).toEqual([TEXT]);
  });

  it('shows the list without status when GitHub does not answer', async () => {
    const suggestions = new FakeSuggestionsApi();
    await suggestions.submit('Primera sugerencia de maria', null);
    suggestions.statusUnknown = true;
    renderPage(suggestions);

    const list = await screen.findByRole('list', { name: mine.title });
    expect(list).not.toHaveTextContent(es.suggestions.statuses.open);
  });

  it('says when the list cannot be loaded, and loads it again', async () => {
    const suggestions = new FakeSuggestionsApi();
    suggestions.mineError = new NetworkError();
    renderPage(suggestions);

    expect(await screen.findByText(mine.loadFailed)).toBeInTheDocument();
    suggestions.mineError = null;
    await userEvent.click(screen.getByRole('button', { name: mine.retry }));

    expect(await screen.findByText(mine.empty)).toBeInTheDocument();
  });
});
