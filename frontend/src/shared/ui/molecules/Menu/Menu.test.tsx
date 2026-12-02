import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { Menu } from './Menu';

const actions = [
  { label: 'Cambiar de sección', onSelect: vi.fn() },
  { label: 'Ver producto', onSelect: vi.fn() },
  { label: 'Quitar de la lista', onSelect: vi.fn() },
];

describe('Menu', () => {
  it('lists its actions as menu items', () => {
    render(<Menu label="Acciones" actions={actions} />);

    expect(screen.getByRole('menu', { name: 'Acciones' })).toBeInTheDocument();
    expect(screen.getAllByRole('menuitem').map((item) => item.textContent)).toEqual([
      'Cambiar de sección',
      'Ver producto',
      'Quitar de la lista',
    ]);
  });

  it('focuses the first action when it opens', () => {
    render(<Menu label="Acciones" actions={actions} />);

    expect(screen.getByRole('menuitem', { name: 'Cambiar de sección' })).toHaveFocus();
  });

  it('moves between actions with the arrow keys, wrapping around', async () => {
    render(<Menu label="Acciones" actions={actions} />);

    await userEvent.keyboard('{ArrowDown}');
    expect(screen.getByRole('menuitem', { name: 'Ver producto' })).toHaveFocus();

    await userEvent.keyboard('{ArrowUp}{ArrowUp}');
    expect(screen.getByRole('menuitem', { name: 'Quitar de la lista' })).toHaveFocus();

    await userEvent.keyboard('{ArrowDown}');
    expect(screen.getByRole('menuitem', { name: 'Cambiar de sección' })).toHaveFocus();
  });

  it('jumps to the first and last action with Home and End', async () => {
    render(<Menu label="Acciones" actions={actions} />);

    await userEvent.keyboard('{End}');
    expect(screen.getByRole('menuitem', { name: 'Quitar de la lista' })).toHaveFocus();

    await userEvent.keyboard('{Home}');
    expect(screen.getByRole('menuitem', { name: 'Cambiar de sección' })).toHaveFocus();
  });

  it('emits the chosen action', async () => {
    const onSelect = vi.fn();
    render(<Menu label="Acciones" actions={[{ label: 'Quitar', onSelect }]} />);

    await userEvent.click(screen.getByRole('menuitem', { name: 'Quitar' }));

    expect(onSelect).toHaveBeenCalledOnce();
  });

  it('marks the chosen action as a checked radio item', () => {
    render(
      <Menu
        label="Sección"
        actions={[
          { label: 'Automática', onSelect: vi.fn(), selected: false },
          { label: 'Panadería', onSelect: vi.fn(), selected: true },
        ]}
      />,
    );

    expect(screen.getByRole('menuitemradio', { name: 'Panadería' })).toBeChecked();
    expect(screen.getByRole('menuitemradio', { name: 'Automática' })).not.toBeChecked();
  });

  it('moves between radio items with the arrow keys', async () => {
    render(
      <Menu
        label="Sección"
        actions={[
          { label: 'Automática', onSelect: vi.fn(), selected: false },
          { label: 'Panadería', onSelect: vi.fn(), selected: true },
        ]}
      />,
    );

    await userEvent.keyboard('{ArrowDown}');

    expect(screen.getByRole('menuitemradio', { name: 'Panadería' })).toHaveFocus();
  });
});
