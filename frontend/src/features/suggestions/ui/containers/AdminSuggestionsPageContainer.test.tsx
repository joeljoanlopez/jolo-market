import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { admin, FakeAuthGateway, maria, withSuggestions } from '@/test/FakeAuthGateway';
import { badGateway, FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { renderApp } from '@/test/renderApp';

const copy = es.suggestions.admin;

function renderAdminPage(suggestions = new FakeSuggestionsApi(), user = withSuggestions(admin)) {
  renderApp('/admin/suggestions', { auth: FakeAuthGateway.loggedInAs(user), suggestions });
  return suggestions;
}

async function listedTitles() {
  const list = await screen.findByRole('list', { name: copy.list });
  return within(list)
    .getAllByRole('listitem')
    .map((item) => within(item).getByRole('link').textContent);
}

describe('AdminSuggestionsPageContainer (PD-212)', () => {
  it('starts on Activas, with the open issues and the author of those sent from the app', async () => {
    const suggestions = new FakeSuggestionsApi();
    await suggestions.submit('Sugerencia de maria desde la app', 'feature');
    suggestions.openByHand('Cerrada a mano', { status: 'closed' });
    renderAdminPage(suggestions);

    expect(await screen.findByRole('heading', { level: 1, name: copy.title })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: copy.states.open })).toHaveAttribute(
      'aria-pressed',
      'true',
    );
    expect(await listedTitles()).toEqual(['Sugerencia de maria desde la app']);
    expect(screen.getByText('Enviada por maria')).toBeInTheDocument();
  });

  it('shows the closed issues under Cerradas, without author when opened by hand', async () => {
    const suggestions = new FakeSuggestionsApi();
    await suggestions.submit('Sugerencia de maria desde la app', 'feature');
    suggestions.openByHand('Cerrada a mano', { status: 'closed' });
    renderAdminPage(suggestions);
    await listedTitles();

    await userEvent.click(screen.getByRole('button', { name: copy.states.closed }));

    expect(await listedTitles()).toEqual(['Cerrada a mano']);
    expect(screen.queryByText(/Enviada por/)).not.toBeInTheDocument();
    expect(suggestions.pagesRequested.at(-1)).toEqual({ state: 'closed', page: 1 });
  });

  it('says when a filter has nothing', async () => {
    renderAdminPage();

    expect(await screen.findByText(copy.empty.open)).toBeInTheDocument();
  });

  it('loads 30 more with "Más" while GitHub has more', async () => {
    const suggestions = new FakeSuggestionsApi();
    for (let index = 1; index <= 31; index++) {
      suggestions.openByHand(`Sugerencia ${String(index)}`);
    }
    renderAdminPage(suggestions);
    expect(await listedTitles()).toHaveLength(30);

    await userEvent.click(screen.getByRole('button', { name: copy.more }));

    expect(await screen.findByText('Sugerencia 1')).toBeInTheDocument();
    expect(await listedTitles()).toHaveLength(31);
    expect(screen.queryByRole('button', { name: copy.more })).not.toBeInTheDocument();
  });

  it('shows an error when GitHub fails, and tries again', async () => {
    const suggestions = new FakeSuggestionsApi();
    suggestions.allError = badGateway();
    renderAdminPage(suggestions);

    expect(await screen.findByText(copy.loadFailed)).toBeInTheDocument();
    suggestions.allError = null;
    await userEvent.click(screen.getByRole('button', { name: copy.retry }));

    expect(await screen.findByText(copy.empty.open)).toBeInTheDocument();
  });

  it('is not found for a USER (PD-15)', async () => {
    renderAdminPage(new FakeSuggestionsApi(), withSuggestions(maria));

    expect(
      await screen.findByRole('heading', { level: 1, name: es.notFound.title }),
    ).toBeInTheDocument();
  });

  it('is not found when suggestions are not configured (PD-205)', async () => {
    renderAdminPage(new FakeSuggestionsApi(), admin);

    expect(
      await screen.findByRole('heading', { level: 1, name: es.notFound.title }),
    ).toBeInTheDocument();
  });
});

describe('administration navigation (PD-218)', () => {
  const nav = es.admin.nav;

  it('links Usuarios and Sugerencias, marking the current page, when suggestions exist', async () => {
    renderApp('/admin/users', { auth: FakeAuthGateway.loggedInAs(withSuggestions(admin)) });

    const navigation = await screen.findByRole('navigation', { name: nav.label });
    expect(within(navigation).getByRole('link', { name: nav.users })).toHaveAttribute(
      'aria-current',
      'page',
    );
    expect(within(navigation).getByRole('link', { name: nav.suggestions })).toHaveAttribute(
      'href',
      '/admin/suggestions',
    );
  });

  it('marks Sugerencias on the suggestions page', async () => {
    renderAdminPage();

    const navigation = await screen.findByRole('navigation', { name: nav.label });
    expect(within(navigation).getByRole('link', { name: nav.suggestions })).toHaveAttribute(
      'aria-current',
      'page',
    );
  });

  it('does not exist without suggestions', async () => {
    renderApp('/admin/users', { auth: FakeAuthGateway.loggedInAs(admin) });

    await screen.findByRole('heading', { level: 1, name: es.admin.users.title });
    expect(screen.queryByRole('navigation', { name: nav.label })).not.toBeInTheDocument();
  });
});

describe('AdminSuggestionsPageContainer: Reintentar (PD-226)', () => {
  const rewrite = es.suggestions.rewrite;

  async function withFailedSuggestion(): Promise<FakeSuggestionsApi> {
    const suggestions = new FakeSuggestionsApi();
    await suggestions.submit('Sugerencia de maria desde la app', 'feature');
    const [issue] = suggestions.issues;
    if (issue !== undefined) {
      issue.rewriteStatus = 'failed';
    }
    suggestions.openByHand('Abierta a mano');
    return suggestions;
  }

  it('retries the failed suggestion of a user, and offers nothing on issues opened by hand', async () => {
    const suggestions = await withFailedSuggestion();
    renderAdminPage(suggestions, withSuggestions(admin, { issueRewrite: true }));
    await listedTitles();

    expect(screen.getAllByRole('button', { name: rewrite.retry })).toHaveLength(1);
    await userEvent.click(screen.getByRole('button', { name: rewrite.retry }));

    expect(await screen.findByText(rewrite.rewriting)).toBeInTheDocument();
    expect(suggestions.retried).toEqual(['suggestion-1']);
  });

  it('keeps the button and says so when the retry fails (PD-230)', async () => {
    const suggestions = await withFailedSuggestion();
    suggestions.retryError = badGateway();
    renderAdminPage(suggestions, withSuggestions(admin, { issueRewrite: true }));
    await listedTitles();

    await userEvent.click(screen.getByRole('button', { name: rewrite.retry }));

    expect(await screen.findByRole('alert')).toHaveTextContent(rewrite.failed);
    expect(screen.getByRole('button', { name: rewrite.retry })).toBeInTheDocument();
  });

  it('shows no button without the issue AI (PD-227)', async () => {
    renderAdminPage(await withFailedSuggestion());
    await listedTitles();

    expect(screen.queryByRole('button', { name: rewrite.retry })).not.toBeInTheDocument();
  });
});
