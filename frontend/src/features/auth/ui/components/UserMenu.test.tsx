import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { describe, expect, it, vi } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import { UserMenu } from './UserMenu';

const copy = es.auth.userMenu;

function renderMenu(props: Partial<Parameters<typeof UserMenu>[0]> = {}) {
  const handlers = { onThemeChange: vi.fn(), onLogOut: vi.fn() };
  renderWithProviders(
    <MemoryRouter>
      <UserMenu
        username="maria"
        showAdminLinks={false}
        showSuggestions={false}
        theme="system"
        pending={false}
        failed={false}
        {...handlers}
        {...props}
      />
    </MemoryRouter>,
  );
  return handlers;
}

const open = () => userEvent.click(screen.getByRole('button', { name: copy.open }));

describe('UserMenu', () => {
  it('shows the initials of the user on the avatar, with the menu closed', () => {
    renderMenu({ username: 'ana.lopez' });

    expect(screen.getByRole('button', { name: copy.open })).toHaveTextContent('AL');
    expect(screen.queryByText('ana.lopez')).not.toBeInTheDocument();
  });

  it('shows the user name when opened', async () => {
    renderMenu();

    await open();

    expect(screen.getByText('maria')).toBeInTheDocument();
  });

  it('links to the profile', async () => {
    renderMenu();

    await open();

    expect(screen.getByRole('link', { name: copy.profile })).toHaveAttribute('href', '/profile');
  });

  it('links to the suggestions only when asked (PD-205, PD-211)', async () => {
    renderMenu({ showSuggestions: true });

    await open();

    expect(screen.getByRole('link', { name: copy.suggestions })).toHaveAttribute(
      'href',
      '/suggestions',
    );
  });

  it('has no suggestions entry when they are not configured (PD-205)', async () => {
    renderMenu();

    await open();

    expect(screen.queryByRole('link', { name: copy.suggestions })).not.toBeInTheDocument();
  });

  it('links to the administration only when asked (PD-15)', async () => {
    renderMenu({ showAdminLinks: true });

    await open();

    expect(screen.getByRole('link', { name: copy.admin })).toHaveAttribute('href', '/admin/users');
  });

  it('hides the administration from a regular user (PD-15)', async () => {
    renderMenu({ showAdminLinks: false });

    await open();

    expect(screen.queryByRole('link', { name: copy.admin })).not.toBeInTheDocument();
  });

  it('offers Sistema, Claro and Oscuro, in that order, with the current one chosen (PD-76)', async () => {
    renderMenu({ theme: 'dark' });

    await open();

    const group = screen.getByRole('radiogroup', { name: es.theme.label });
    expect(
      screen.getAllByRole('radio').map((radio) => radio.closest('label')?.textContent),
    ).toEqual([es.theme.options.system, es.theme.options.light, es.theme.options.dark]);
    expect(group).toBeInTheDocument();
    expect(screen.getByRole('radio', { name: es.theme.options.dark })).toBeChecked();
  });

  it('emits the chosen theme', async () => {
    const { onThemeChange } = renderMenu();
    await open();

    await userEvent.click(screen.getByRole('radio', { name: es.theme.options.light }));

    expect(onThemeChange).toHaveBeenCalledWith('light');
  });

  it('emits the logout', async () => {
    const { onLogOut } = renderMenu();
    await open();

    await userEvent.click(screen.getByRole('button', { name: copy.logOut }));

    expect(onLogOut).toHaveBeenCalledOnce();
  });

  it('cannot log out twice while the first logout is pending', async () => {
    renderMenu({ pending: true });

    await open();

    expect(screen.getByRole('button', { name: copy.logOut })).toBeDisabled();
  });

  it('says when the logout failed and keeps the menu open', async () => {
    const { onLogOut } = renderMenu({ failed: true });
    await open();

    expect(screen.getByRole('alert')).toHaveTextContent(es.auth.session.logOutFailed);
    await userEvent.click(screen.getByRole('button', { name: copy.logOut }));
    expect(onLogOut).toHaveBeenCalledOnce();
    expect(screen.getByRole('alert')).toBeInTheDocument();
  });

  it('closes with Escape and gives the focus back to the avatar', async () => {
    renderMenu();
    await open();

    await userEvent.keyboard('{Escape}');

    expect(screen.queryByText('maria')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: copy.open })).toHaveFocus();
  });

  it('closes after following a link', async () => {
    renderMenu();
    await open();

    await userEvent.click(screen.getByRole('link', { name: copy.profile }));

    expect(screen.queryByText('maria')).not.toBeInTheDocument();
  });
});
