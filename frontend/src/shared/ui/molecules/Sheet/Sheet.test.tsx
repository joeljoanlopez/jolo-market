import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { Sheet } from './Sheet';

function renderSheet(onClose = vi.fn()) {
  render(
    <>
      <button type="button">Fuera</button>
      <Sheet label="Acciones" closeLabel="Cerrar" onClose={onClose}>
        <button type="button">Primera</button>
        <button type="button">Segunda</button>
      </Sheet>
    </>,
  );
  return onClose;
}

describe('Sheet', () => {
  it('is a modal dialog with an accessible name', () => {
    renderSheet();

    expect(screen.getByRole('dialog', { name: 'Acciones' })).toHaveAttribute('aria-modal', 'true');
  });

  it('shows its title as a heading when it has one', () => {
    render(
      <Sheet label="Opciones" title="Opciones" closeLabel="Cerrar" onClose={vi.fn()}>
        <button type="button">Primera</button>
      </Sheet>,
    );

    expect(screen.getByRole('heading', { name: 'Opciones' })).toBeInTheDocument();
  });

  it('has no heading without a title', () => {
    renderSheet();

    expect(screen.queryByRole('heading')).not.toBeInTheDocument();
  });

  it('moves the focus inside when it opens', () => {
    renderSheet();

    expect(screen.getByRole('dialog')).toContainElement(document.activeElement as HTMLElement);
  });

  it('closes with Escape', async () => {
    const onClose = renderSheet();

    await userEvent.keyboard('{Escape}');

    expect(onClose).toHaveBeenCalledOnce();
  });

  it('closes with Escape after the focus left it, as when a focused control is disabled', async () => {
    const onClose = renderSheet();

    (document.activeElement as HTMLElement).blur();
    expect(document.activeElement).toBe(document.body);
    await userEvent.keyboard('{Escape}');

    expect(onClose).toHaveBeenCalledOnce();
  });

  it('closes when the backdrop is clicked', async () => {
    const onClose = renderSheet();

    await userEvent.click(screen.getByTestId('sheet-backdrop'));

    expect(onClose).toHaveBeenCalledOnce();
  });

  it('closes with its close button', async () => {
    const onClose = renderSheet();

    await userEvent.click(screen.getByRole('button', { name: 'Cerrar' }));

    expect(onClose).toHaveBeenCalledOnce();
  });

  it('keeps the focus inside while tabbing forward', async () => {
    renderSheet();

    for (let i = 0; i < 6; i += 1) {
      await userEvent.tab();
      expect(screen.getByRole('dialog')).toContainElement(document.activeElement as HTMLElement);
    }
  });

  it('keeps the focus inside while tabbing backward', async () => {
    renderSheet();

    for (let i = 0; i < 6; i += 1) {
      await userEvent.tab({ shift: true });
      expect(screen.getByRole('dialog')).toContainElement(document.activeElement as HTMLElement);
    }
  });
});
