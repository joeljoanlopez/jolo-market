import { act, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import {
  FAKE_ACTIVATION_TOKEN,
  FakeAuthGateway,
  admin,
  maria,
  withSuggestions,
} from '@/test/FakeAuthGateway';
import { FakeSystemColorScheme } from '@/test/FakeSystemColorScheme';
import { FakeViewport } from '@/test/FakeViewport';
import { InMemoryThemePreferenceStore } from '@/test/InMemoryThemePreferenceStore';
import { locationOf, renderApp } from '@/test/renderApp';

function renderLoggedInAt(path: string) {
  return renderApp(path, { auth: FakeAuthGateway.loggedInAs(maria) });
}

describe('App', () => {
  it('shows the app shell with the home page at /', async () => {
    renderLoggedInAt('/');

    expect(
      await screen.findByRole('heading', { level: 1, name: es.home.title }),
    ).toBeInTheDocument();
    expect(screen.getByRole('banner')).toHaveTextContent(es.app.name);
  });

  it('shows the search page at /search, with the catalog wired in', async () => {
    renderLoggedInAt('/search?q=leche');

    expect(
      await screen.findByRole('heading', { level: 1, name: es.catalog.search.title }),
    ).toBeInTheDocument();
    expect(await screen.findByText('No hay resultados para «leche».')).toBeInTheDocument();
  });

  it('shows the not-found page for an unknown route', async () => {
    renderLoggedInAt('/this-page-does-not-exist');

    expect(
      await screen.findByRole('heading', { level: 1, name: es.notFound.title }),
    ).toBeInTheDocument();
  });

  describe('suggestions (PD-205, PD-211)', () => {
    it('shows the suggestions page when they are configured, marking no navigation entry', async () => {
      renderApp('/suggestions', { auth: FakeAuthGateway.loggedInAs(withSuggestions(maria)) });

      expect(
        await screen.findByRole('heading', { level: 1, name: es.suggestions.title }),
      ).toBeInTheDocument();
      const navigation = screen.getByRole('navigation', { name: es.nav.label });
      expect(within(navigation).queryByRole('link', { current: 'page' })).not.toBeInTheDocument();
    });

    it('shows the not-found page at /suggestions when they are not configured', async () => {
      renderLoggedInAt('/suggestions');

      expect(
        await screen.findByRole('heading', { level: 1, name: es.notFound.title }),
      ).toBeInTheDocument();
    });
  });

  describe('pages inside the shell (E22.21, PD-154)', () => {
    it('shows the profile page under the navigation', async () => {
      renderLoggedInAt('/profile');

      expect(
        await screen.findByRole('heading', { level: 1, name: es.auth.profile.title }),
      ).toBeInTheDocument();
      expect(screen.getByRole('navigation', { name: es.nav.label })).toBeInTheDocument();
    });

    it('shows the users administration page under the navigation', async () => {
      renderApp('/admin/users', { auth: FakeAuthGateway.loggedInAs(admin) });

      expect(
        await screen.findByRole('heading', { level: 1, name: es.admin.users.title }),
      ).toBeInTheDocument();
      expect(screen.getByRole('navigation', { name: es.nav.label })).toBeInTheDocument();
    });
  });

  describe('navigation (PD-155)', () => {
    const entries = [es.nav.lists, es.nav.recipes, es.nav.receipts, es.nav.search, es.nav.profile];

    it('shows the bottom bar on a phone, with every entry and the current one marked', async () => {
      renderApp('/search?q=leche', { auth: FakeAuthGateway.loggedInAs(maria) });

      const nav = await screen.findByRole('navigation', { name: es.nav.label });
      for (const name of entries) {
        expect(within(nav).getByRole('link', { name })).toBeInTheDocument();
      }
      expect(within(nav).getByRole('link', { name: es.nav.search })).toHaveAttribute(
        'aria-current',
        'page',
      );
      expect(within(nav).getByRole('link', { name: es.nav.lists })).not.toHaveAttribute(
        'aria-current',
      );
    });

    it('shows Recetas as the second entry and marks it on a recipe page (PD-172)', async () => {
      renderApp('/recipes/join/abc', { auth: FakeAuthGateway.loggedInAs(maria) });

      const nav = await screen.findByRole('navigation', { name: es.nav.label });
      expect(
        within(nav)
          .getAllByRole('link')
          .map((link) => link.textContent),
      ).toEqual(entries);
      expect(within(nav).getByRole('link', { name: es.nav.recipes })).toHaveAttribute(
        'href',
        '/recipes',
      );
      expect(within(nav).getByRole('link', { name: es.nav.recipes })).toHaveAttribute(
        'aria-current',
        'page',
      );
    });

    it.each(['/receipts', '/receipts?list=list-1', '/receipts/7', '/receipts/join/abc'])(
      'shows Tickets as the third entry and marks it on %s (PD-188)',
      async (path) => {
        renderApp(path, { auth: FakeAuthGateway.loggedInAs(maria) });

        const nav = await screen.findByRole('navigation', { name: es.nav.label });
        expect(
          within(nav)
            .getAllByRole('link')
            .map((link) => link.textContent),
        ).toEqual(entries);
        expect(within(nav).getByRole('link', { name: es.nav.receipts })).toHaveAttribute(
          'href',
          '/receipts',
        );
        expect(within(nav).getByRole('link', { name: es.nav.receipts })).toHaveAttribute(
          'aria-current',
          'page',
        );
      },
    );

    it('shows the app name and the user menu in a compact bar on a phone', async () => {
      renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria) });

      const banner = screen.getByRole('banner');
      expect(banner).toHaveTextContent(es.app.name);
      expect(
        await within(banner).findByRole('button', { name: es.auth.userMenu.open }),
      ).toBeVisible();
      expect(screen.queryByRole('searchbox', { name: es.nav.searchField })).not.toBeInTheDocument();
    });

    it('shows the top bar on a desktop, with the same entries and a search field', async () => {
      renderApp('/profile', {
        auth: FakeAuthGateway.loggedInAs(maria),
        viewport: new FakeViewport(true),
      });

      const nav = await screen.findByRole('navigation', { name: es.nav.label });
      for (const name of entries) {
        expect(within(nav).getByRole('link', { name })).toBeInTheDocument();
      }
      expect(within(nav).getByRole('link', { name: es.nav.profile })).toHaveAttribute(
        'aria-current',
        'page',
      );
      expect(screen.getAllByRole('navigation', { name: es.nav.label })).toHaveLength(1);
      expect(screen.getByRole('searchbox', { name: es.nav.searchField })).toBeInTheDocument();
    });

    it('searches from the top bar', async () => {
      const router = renderApp('/profile', {
        auth: FakeAuthGateway.loggedInAs(maria),
        viewport: new FakeViewport(true),
      });

      await userEvent.type(
        await screen.findByRole('searchbox', { name: es.nav.searchField }),
        'leche{Enter}',
      );

      expect(locationOf(router)).toBe('/search?q=leche');
    });

    it('switches between the bars when the window is resized', async () => {
      const viewport = new FakeViewport(false);
      renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria), viewport });
      await screen.findByRole('navigation', { name: es.nav.label });
      expect(screen.queryByRole('searchbox', { name: es.nav.searchField })).not.toBeInTheDocument();

      act(() => {
        viewport.switchTo(true);
      });

      expect(screen.getByRole('searchbox', { name: es.nav.searchField })).toBeInTheDocument();
    });

    it.each([
      ['/login', false],
      ['/setup', true],
      [`/activate/${FAKE_ACTIVATION_TOKEN}`, false],
    ])('shows no navigation on %s', async (path, setupRequired) => {
      const auth = new FakeAuthGateway();
      auth.setupRequired = setupRequired;
      renderApp(path, { auth });

      await screen.findByRole('heading', { level: 1 });
      expect(screen.queryByRole('navigation')).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: es.auth.userMenu.open })).not.toBeInTheDocument();
    });

    it('keeps the bottom bar clear of the notch with viewport-fit=cover', () => {
      const html = readFileSync(resolve(import.meta.dirname, '../../index.html'), 'utf8');

      expect(html).toMatch(/<meta name="viewport"[^>]*viewport-fit=cover/);
    });
  });

  describe('theme', () => {
    afterEach(() => {
      delete document.documentElement.dataset.theme;
    });

    it('paints the stored theme on pages without the header too (PD-75)', async () => {
      renderApp('/login', { themeStore: new InMemoryThemePreferenceStore('dark') });

      expect(
        await screen.findByRole('heading', { level: 1, name: es.auth.login.title }),
      ).toBeInTheDocument();
      expect(document.documentElement.dataset.theme).toBe('dark');
    });

    it('follows the system theme live on the login page (PD-74)', async () => {
      const system = new FakeSystemColorScheme(false);
      renderApp('/login', { systemColorScheme: system });
      await screen.findByRole('heading', { level: 1, name: es.auth.login.title });

      act(() => {
        system.switchTo(true);
      });

      expect(document.documentElement.dataset.theme).toBe('dark');
    });
  });
});
