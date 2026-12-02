import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { List, Search, User } from 'lucide-react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it, vi } from 'vitest';

import { TopNav } from './TopNav';

const items = [
  { to: '/', label: 'Listas', icon: List, current: false },
  { to: '/search', label: 'Buscar', icon: Search, current: true },
  { to: '/profile', label: 'Perfil', icon: User, current: false },
];

function renderNav(onSearch = vi.fn()) {
  render(
    <MemoryRouter>
      <TopNav
        label="Navegación principal"
        brand="jolo-market"
        items={items}
        searchLabel="Buscar productos"
        onSearch={onSearch}
        end={<button type="button">Menú de usuario</button>}
      />
    </MemoryRouter>,
  );
  return onSearch;
}

describe('TopNav', () => {
  it('shows the brand linking home, the entries and the end slot', () => {
    renderNav();

    expect(screen.getByRole('link', { name: 'jolo-market' })).toHaveAttribute('href', '/');
    expect(screen.getByRole('link', { name: 'Listas' })).toHaveAttribute('href', '/');
    expect(screen.getByRole('link', { name: 'Buscar' })).toHaveAttribute('href', '/search');
    expect(screen.getByRole('link', { name: 'Perfil' })).toHaveAttribute('href', '/profile');
    expect(screen.getByRole('button', { name: 'Menú de usuario' })).toBeInTheDocument();
  });

  it('marks only the current entry', () => {
    renderNav();

    expect(screen.getByRole('link', { name: 'Buscar' })).toHaveAttribute('aria-current', 'page');
    expect(screen.getByRole('link', { name: 'Listas' })).not.toHaveAttribute('aria-current');
  });

  it('submits the search field with the typed query', async () => {
    const onSearch = renderNav();

    await userEvent.type(
      screen.getByRole('searchbox', { name: 'Buscar productos' }),
      'leche{Enter}',
    );

    expect(onSearch).toHaveBeenCalledExactlyOnceWith('leche');
  });

  it('does not search for an empty query', async () => {
    const onSearch = renderNav();

    await userEvent.type(screen.getByRole('searchbox'), '   {Enter}');

    expect(onSearch).not.toHaveBeenCalled();
  });

  it('gives every entry a touch target of at least 44 px', () => {
    renderNav();

    for (const name of ['Listas', 'Buscar', 'Perfil']) {
      expect(screen.getByRole('link', { name })).toHaveClass('min-h-11');
    }
  });
});
