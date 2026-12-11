import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria, withSuggestions } from '@/test/FakeAuthGateway';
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
