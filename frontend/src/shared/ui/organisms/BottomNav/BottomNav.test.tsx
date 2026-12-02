import { render, screen } from '@testing-library/react';
import { List, Search, User } from 'lucide-react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';

import { BottomNav } from './BottomNav';

const items = [
  { to: '/', label: 'Listas', icon: List, current: true },
  { to: '/search', label: 'Buscar', icon: Search, current: false },
  { to: '/profile', label: 'Perfil', icon: User, current: false },
];

function renderNav() {
  render(
    <MemoryRouter>
      <BottomNav label="Navegación principal" items={items} />
    </MemoryRouter>,
  );
}

describe('BottomNav', () => {
  it('is a navigation landmark with its entries pointing at their routes', () => {
    renderNav();

    const nav = screen.getByRole('navigation', { name: 'Navegación principal' });
    expect(nav).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Listas' })).toHaveAttribute('href', '/');
    expect(screen.getByRole('link', { name: 'Buscar' })).toHaveAttribute('href', '/search');
    expect(screen.getByRole('link', { name: 'Perfil' })).toHaveAttribute('href', '/profile');
  });

  it('marks only the current entry', () => {
    renderNav();

    expect(screen.getByRole('link', { name: 'Listas' })).toHaveAttribute('aria-current', 'page');
    expect(screen.getByRole('link', { name: 'Buscar' })).not.toHaveAttribute('aria-current');
    expect(screen.getByRole('link', { name: 'Perfil' })).not.toHaveAttribute('aria-current');
  });

  it('gives every entry a touch target of at least 44 px', () => {
    renderNav();

    for (const link of screen.getAllByRole('link')) {
      expect(link).toHaveClass('min-h-11', 'min-w-11');
    }
  });

  it('keeps clear of the home indicator of a phone', () => {
    renderNav();

    expect(screen.getByRole('navigation')).toHaveClass('pb-safe');
  });
});
