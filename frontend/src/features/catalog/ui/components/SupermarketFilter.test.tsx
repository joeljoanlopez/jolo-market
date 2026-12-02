import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import { SupermarketFilter } from './SupermarketFilter';

const supermarkets = [
  { id: 'mercadona', name: 'Mercadona' },
  { id: 'aldi', name: 'Aldi' },
];

function group() {
  return screen.getByRole('group', { name: es.catalog.search.supermarket });
}

describe('SupermarketFilter', () => {
  it('offers "all" and then every supermarket as a chip', () => {
    renderWithProviders(
      <SupermarketFilter supermarkets={supermarkets} value={undefined} onChange={vi.fn()} />,
    );

    expect(
      within(group())
        .getAllByRole('button')
        .map((chip) => chip.textContent),
    ).toEqual([es.catalog.search.allSupermarkets, 'Mercadona', 'Aldi']);
  });

  it('presses the chosen chip, and "all" when there is no filter', () => {
    const { rerender } = renderWithProviders(
      <SupermarketFilter supermarkets={supermarkets} value={undefined} onChange={vi.fn()} />,
    );
    expect(
      within(group()).getByRole('button', { name: es.catalog.search.allSupermarkets }),
    ).toHaveAttribute('aria-pressed', 'true');

    rerender(<SupermarketFilter supermarkets={supermarkets} value="aldi" onChange={vi.fn()} />);

    expect(within(group()).getByRole('button', { name: 'Aldi' })).toHaveAttribute(
      'aria-pressed',
      'true',
    );
    expect(within(group()).getByRole('button', { name: 'Mercadona' })).toHaveAttribute(
      'aria-pressed',
      'false',
    );
  });

  it('emits the chosen slug, and undefined for "all"', async () => {
    const onChange = vi.fn();
    renderWithProviders(
      <SupermarketFilter supermarkets={supermarkets} value="mercadona" onChange={onChange} />,
    );

    await userEvent.click(within(group()).getByRole('button', { name: 'Aldi' }));
    await userEvent.click(
      within(group()).getByRole('button', { name: es.catalog.search.allSupermarkets }),
    );

    expect(onChange.mock.calls).toEqual([['aldi'], [undefined]]);
  });

  it('keeps every chip at least 44 px high and scrolls on its own on a phone (PD-158)', () => {
    renderWithProviders(
      <SupermarketFilter supermarkets={supermarkets} value={undefined} onChange={vi.fn()} />,
    );

    expect(group()).toHaveClass('overflow-x-auto');
    expect(within(group()).getByRole('button', { name: 'Aldi' })).toHaveClass('h-11');
  });
});
