import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';

import { FakeViewport } from '@/test/FakeViewport';
import { ViewportContext } from '@/shared/ui/viewport/viewportContext';

import { OptionsSheet } from './OptionsSheet';

function Counter() {
  const [count, setCount] = useState(0);
  return (
    <button
      type="button"
      onClick={() => {
        setCount((current) => current + 1);
      }}
    >
      {`Contar ${String(count)}`}
    </button>
  );
}

function renderSheet({ desktop = false } = {}) {
  const viewport = new FakeViewport(desktop);
  render(
    <ViewportContext value={viewport}>
      <OptionsSheet label="Opciones" closeLabel="Cerrar">
        {(close) => (
          <>
            <Counter />
            <button type="button" onClick={close}>
              Ir a otra página
            </button>
          </>
        )}
      </OptionsSheet>
    </ViewportContext>,
  );
  return viewport;
}

const trigger = () => screen.getByRole('button', { name: 'Opciones' });
const sheet = () => screen.queryByRole('dialog', { name: 'Opciones' });

describe('OptionsSheet', () => {
  it('shows a closed "⋯" button that opens a dialog on a phone', () => {
    renderSheet();

    expect(trigger()).toHaveAttribute('aria-haspopup', 'dialog');
    expect(trigger()).toHaveAttribute('aria-expanded', 'false');
    expect(sheet()).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Contar 0' })).not.toBeInTheDocument();
  });

  it('renders nothing from md up (PD-219)', () => {
    renderSheet({ desktop: true });

    expect(screen.queryByRole('button', { name: 'Opciones' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Contar 0' })).not.toBeInTheDocument();
  });

  it('opens a sheet titled "Opciones" with its content', async () => {
    renderSheet();

    await userEvent.click(trigger());

    expect(sheet()).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Opciones' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Contar 0' })).toBeInTheDocument();
    expect(trigger()).toHaveAttribute('aria-expanded', 'true');
  });

  it('stays open after an action that stays on the page (PD-220)', async () => {
    renderSheet();
    await userEvent.click(trigger());

    await userEvent.click(screen.getByRole('button', { name: 'Contar 0' }));

    expect(sheet()).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Contar 1' })).toBeInTheDocument();
  });

  it.each([
    ['its close button', () => userEvent.click(screen.getByRole('button', { name: 'Cerrar' }))],
    ['the backdrop', () => userEvent.click(screen.getByTestId('sheet-backdrop'))],
    ['Escape', () => userEvent.keyboard('{Escape}')],
  ])('closes with %s and returns the focus to the button (PD-220)', async (_way, close) => {
    renderSheet();
    await userEvent.click(trigger());

    await close();

    expect(sheet()).not.toBeInTheDocument();
    expect(trigger()).toHaveFocus();
    expect(trigger()).toHaveAttribute('aria-expanded', 'false');
  });

  it('lets its content close it when an action leaves the page (PD-220)', async () => {
    renderSheet();
    await userEvent.click(trigger());

    await userEvent.click(screen.getByRole('button', { name: 'Ir a otra página' }));

    expect(sheet()).not.toBeInTheDocument();
  });
});
