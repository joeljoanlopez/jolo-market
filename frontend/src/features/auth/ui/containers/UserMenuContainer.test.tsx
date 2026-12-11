import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it } from 'vitest';

import { NetworkError } from '@/shared/http/errors';
import es from '@/shared/i18n/locales/es.json';
import {
  admin,
  FakeAuthGateway,
  maria,
  unauthorized,
  withSuggestions,
} from '@/test/FakeAuthGateway';
import { InMemoryThemePreferenceStore } from '@/test/InMemoryThemePreferenceStore';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.auth.userMenu;

async function openMenu() {
  await userEvent.click(await screen.findByRole('button', { name: copy.open }));
}

describe('UserMenuContainer', () => {
  afterEach(() => {
    delete document.documentElement.dataset.theme;
  });

  it('shows the initials of who is logged in, in the app header', async () => {
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria) });

    expect(await screen.findByRole('button', { name: copy.open })).toHaveTextContent('M');
  });

  it('links the profile for every logged-in user', async () => {
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria) });
    await openMenu();

    expect(
      within(screen.getByRole('dialog')).getByRole('link', { name: copy.profile }),
    ).toHaveAttribute('href', '/profile');
  });

  it('shows "Sugerencias" to every user when suggestions are configured (PD-211)', async () => {
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(withSuggestions(maria)) });
    await openMenu();

    expect(screen.getByRole('link', { name: copy.suggestions })).toHaveAttribute(
      'href',
      '/suggestions',
    );
  });

  it('hides "Sugerencias" when suggestions are not configured (PD-205)', async () => {
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria) });
    await openMenu();

    expect(screen.queryByRole('link', { name: copy.suggestions })).not.toBeInTheDocument();
  });

  it('shows the administration entry to an ADMIN only (PD-15)', async () => {
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(admin) });
    await openMenu();

    expect(screen.getByRole('link', { name: copy.admin })).toHaveAttribute('href', '/admin/users');
  });

  it('does not show the administration entry to a USER (PD-15)', async () => {
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria) });
    await openMenu();

    expect(screen.queryByRole('link', { name: copy.admin })).not.toBeInTheDocument();
  });

  it('shows the stored theme choice (PD-76)', async () => {
    renderApp('/', {
      auth: FakeAuthGateway.loggedInAs(maria),
      themeStore: new InMemoryThemePreferenceStore('light'),
    });
    await openMenu();

    expect(screen.getByRole('radio', { name: es.theme.options.light })).toBeChecked();
  });

  it('paints and stores the chosen theme at once (PD-75)', async () => {
    const themeStore = new InMemoryThemePreferenceStore('system');
    renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria), themeStore });
    await openMenu();

    await userEvent.click(screen.getByRole('radio', { name: es.theme.options.dark }));

    expect(document.documentElement.dataset.theme).toBe('dark');
    expect(themeStore.stored).toBe('dark');
  });

  it('logs out and goes to the login page, without a page to come back to', async () => {
    const auth = FakeAuthGateway.loggedInAs(maria);
    const router = renderApp('/search?q=leche', { auth });
    await openMenu();

    await userEvent.click(screen.getByRole('button', { name: copy.logOut }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/login');
    });
    expect(auth.loggedOut).toBe(1);
    expect(screen.queryByRole('button', { name: copy.open })).not.toBeInTheDocument();
  });

  it('treats a session the server already ended as logged out', async () => {
    const auth = FakeAuthGateway.loggedInAs(maria);
    auth.logOutError = unauthorized();
    const router = renderApp('/', { auth });
    await openMenu();

    await userEvent.click(screen.getByRole('button', { name: copy.logOut }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/login');
    });
  });

  it('keeps the session and says so when the logout did not reach the server', async () => {
    const auth = FakeAuthGateway.loggedInAs(maria);
    auth.logOutError = new NetworkError();
    const router = renderApp('/', { auth });
    await openMenu();

    await userEvent.click(screen.getByRole('button', { name: copy.logOut }));

    expect(await screen.findByRole('alert')).toHaveTextContent(es.auth.session.logOutFailed);
    expect(locationOf(router)).toBe('/');
  });

  it('shows no user menu on the login page', async () => {
    renderApp('/login');

    expect(await screen.findByRole('heading', { name: es.auth.login.title })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: copy.open })).not.toBeInTheDocument();
  });
});
