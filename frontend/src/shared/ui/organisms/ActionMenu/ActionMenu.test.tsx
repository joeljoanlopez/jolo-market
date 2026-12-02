import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { FakeViewport } from '@/test/FakeViewport';
import { ViewportContext } from '@/shared/ui/viewport/viewportContext';

import { ActionMenu } from './ActionMenu';

function renderMenu({ desktop = false, onRemove = vi.fn() } = {}) {
  const viewport = new FakeViewport(desktop);
  render(
    <ViewportContext value={viewport}>
      <button type="button">Fuera</button>
      <ActionMenu
        triggerLabel="Más acciones"
        menuLabel="Acciones"
        closeLabel="Cerrar"
        actions={[
          { label: 'Ver producto', onSelect: vi.fn() },
          { label: 'Quitar de la lista', onSelect: onRemove },
        ]}
      />
    </ViewportContext>,
  );
  return { viewport, onRemove };
}

const trigger = () => screen.getByRole('button', { name: 'Más acciones' });

describe.each([
  ['a phone', false],
  ['a desktop', true],
])('ActionMenu on %s', (_name, desktop) => {
  it('is closed until its button is used', () => {
    renderMenu({ desktop });

    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger()).toHaveAttribute('aria-expanded', 'false');
  });

  it('opens from its button', async () => {
    renderMenu({ desktop });

    await userEvent.click(trigger());

    expect(screen.getByRole('menu', { name: 'Acciones' })).toBeInTheDocument();
    expect(trigger()).toHaveAttribute('aria-expanded', 'true');
  });

  it('opens from the keyboard', async () => {
    renderMenu({ desktop });

    trigger().focus();
    await userEvent.keyboard('{Enter}');

    expect(screen.getByRole('menu')).toBeInTheDocument();
  });

  it('closes with Escape and returns the focus to its button (PD-159)', async () => {
    renderMenu({ desktop });
    await userEvent.click(trigger());

    await userEvent.keyboard('{Escape}');

    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger()).toHaveFocus();
  });

  it('closes after choosing an action, which runs once, and returns the focus', async () => {
    const { onRemove } = renderMenu({ desktop });
    await userEvent.click(trigger());

    await userEvent.click(screen.getByRole('menuitem', { name: 'Quitar de la lista' }));

    expect(onRemove).toHaveBeenCalledOnce();
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger()).toHaveFocus();
  });

  it('moves between actions with the arrow keys', async () => {
    renderMenu({ desktop });
    await userEvent.click(trigger());
    expect(screen.getByRole('menuitem', { name: 'Ver producto' })).toHaveFocus();

    await userEvent.keyboard('{ArrowDown}');

    expect(screen.getByRole('menuitem', { name: 'Quitar de la lista' })).toHaveFocus();
  });
});

describe('ActionMenu on a phone', () => {
  it('shows the actions in a bottom sheet', async () => {
    renderMenu({ desktop: false });

    await userEvent.click(trigger());

    expect(screen.getByRole('dialog', { name: 'Acciones' })).toContainElement(
      screen.getByRole('menu'),
    );
  });

  it('closes when the backdrop is clicked', async () => {
    renderMenu({ desktop: false });
    await userEvent.click(trigger());

    await userEvent.click(screen.getByTestId('sheet-backdrop'));

    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger()).toHaveFocus();
  });

  it('traps the focus while the sheet is open', async () => {
    renderMenu({ desktop: false });
    await userEvent.click(trigger());

    for (let i = 0; i < 6; i += 1) {
      await userEvent.tab();
      expect(screen.getByRole('dialog')).toContainElement(document.activeElement as HTMLElement);
    }
  });
});

describe('ActionMenu on a desktop', () => {
  it('shows the actions in a dropdown, not a dialog', async () => {
    renderMenu({ desktop: true });

    await userEvent.click(trigger());

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('menu')).toBeInTheDocument();
  });

  it('closes with a click outside', async () => {
    renderMenu({ desktop: true });
    await userEvent.click(trigger());

    await userEvent.click(screen.getByRole('button', { name: 'Fuera' }));

    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
  });

  it('stays open when the menu itself is clicked', async () => {
    renderMenu({ desktop: true });
    await userEvent.click(trigger());

    await userEvent.click(screen.getByRole('menu'));

    expect(screen.getByRole('menu')).toBeInTheDocument();
  });
});
