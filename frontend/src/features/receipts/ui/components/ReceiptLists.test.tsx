import { screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';

import { formatPrice } from '@/features/catalog/domain/format';
import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import type { MonthlySpending as Month, ReceiptSummary } from '../../domain/receipt';
import { ConfirmedReceiptsList } from './ConfirmedReceiptsList';
import { MonthlySpending } from './MonthlySpending';
import { PendingReceiptsList } from './PendingReceiptsList';

const copy = es.receipts;

function asShown(text: string | null): string {
  return (text ?? '').replace(/\s/gu, ' ');
}

function summary(overrides: Partial<ReceiptSummary>): ReceiptSummary {
  return {
    id: 'r1',
    status: 'confirmed',
    supermarketId: 'mercadona',
    supermarketName: 'Mercadona',
    date: '2026-11-14',
    totalCents: 2599,
    owner: { id: 'u1', username: 'maria' },
    uploadedAt: new Date('2026-11-14T18:00:00Z'),
    lists: [],
    ...overrides,
  };
}

const href = (id: string) => `/receipts/${id}`;
const me = 'u1';

describe('PendingReceiptsList', () => {
  it('shows the receipts being read and the drafts, each linking to its review', () => {
    renderWithProviders(
      <MemoryRouter>
        <PendingReceiptsList
          receipts={[
            summary({ id: 'r2', status: 'reading', date: null, totalCents: null }),
            summary({ status: 'draft', supermarketName: 'Aldi' }),
          ]}
          currentUserId={me}
          reviewHref={href}
        />
      </MemoryRouter>,
    );

    const list = screen.getByRole('list', { name: copy.pending.title });
    const items = within(list).getAllByRole('listitem');
    expect(items[0]).toHaveTextContent(copy.pending.reading);
    expect(items[1]).toHaveTextContent(copy.pending.draft);
    expect(
      screen.getByRole('link', {
        name: copy.pending.review.replace('{{supermarket}}', 'Aldi'),
      }),
    ).toHaveAttribute('href', '/receipts/r1');
  });

  it('shows nothing without pending receipts', () => {
    const { container } = renderWithProviders(
      <MemoryRouter>
        <PendingReceiptsList receipts={[]} currentUserId={me} reviewHref={href} />
      </MemoryRouter>,
    );

    expect(container).toBeEmptyDOMElement();
  });
});

describe('ConfirmedReceiptsList', () => {
  it('shows date, supermarket and total of each confirmed receipt', () => {
    renderWithProviders(
      <MemoryRouter>
        <ConfirmedReceiptsList receipts={[summary({})]} currentUserId={me} reviewHref={href} />
      </MemoryRouter>,
    );

    const item = within(screen.getByRole('list', { name: copy.confirmed.title })).getByRole(
      'listitem',
    );
    expect(asShown(item.textContent)).toContain('14/11/2026');
    expect(asShown(item.textContent)).toContain('Mercadona');
    expect(asShown(item.textContent)).toContain(asShown(formatPrice(2599)));
    expect(item).not.toHaveTextContent('maria');
    expect(within(item).getByRole('link')).toHaveAttribute('href', '/receipts/r1');
  });

  it('says when there are no confirmed receipts', () => {
    renderWithProviders(
      <MemoryRouter>
        <ConfirmedReceiptsList receipts={[]} currentUserId={me} reviewHref={href} />
      </MemoryRouter>,
    );

    expect(screen.getByText(copy.confirmed.empty)).toBeInTheDocument();
  });
});

describe('shared receipts (PD-190)', () => {
  const joan = { id: 'u2', username: 'joan' };

  it('says whose a shared receipt is, and through which lists it arrives', () => {
    renderWithProviders(
      <MemoryRouter>
        <PendingReceiptsList
          receipts={[
            summary({ status: 'draft', owner: joan, lists: [{ id: 'l1', name: 'Casa' }] }),
          ]}
          currentUserId={me}
          reviewHref={href}
        />
        <ConfirmedReceiptsList
          receipts={[summary({ owner: joan })]}
          currentUserId={me}
          reviewHref={href}
        />
      </MemoryRouter>,
    );

    expect(
      within(screen.getByRole('list', { name: copy.pending.title })).getByRole('listitem'),
    ).toHaveTextContent(
      copy.shared.byThrough.replace('{{username}}', 'joan').replace('{{lists}}', 'Casa'),
    );
    expect(
      within(screen.getByRole('list', { name: copy.confirmed.title })).getByRole('listitem'),
    ).toHaveTextContent(copy.shared.by.replace('{{username}}', 'joan'));
  });

  it("does not name the owner of the user's own receipts, even when linked to a list", () => {
    renderWithProviders(
      <MemoryRouter>
        <ConfirmedReceiptsList
          receipts={[summary({ lists: [{ id: 'l1', name: 'Casa' }] })]}
          currentUserId={me}
          reviewHref={href}
        />
      </MemoryRouter>,
    );

    const item = within(screen.getByRole('list', { name: copy.confirmed.title })).getByRole(
      'listitem',
    );
    expect(item).not.toHaveTextContent('maria');
    expect(item).not.toHaveTextContent('Casa');
  });
});

describe('MonthlySpending', () => {
  const months: Month[] = [
    {
      month: '2026-11',
      totalCents: 3000,
      supermarkets: [
        { supermarketId: 'aldi', supermarketName: 'Aldi', totalCents: 1000 },
        { supermarketId: 'mercadona', supermarketName: 'Mercadona', totalCents: 2000 },
      ],
    },
    {
      month: '2026-10',
      totalCents: 500,
      supermarkets: [{ supermarketId: 'aldi', supermarketName: 'Aldi', totalCents: 500 }],
    },
  ];

  it('shows each month, newest first, with its total and the breakdown per supermarket (PD-70)', () => {
    renderWithProviders(<MonthlySpending months={months} />);

    const november = screen.getByRole('list', {
      name: copy.spending.month.replace('{{month}}', 'noviembre 2026'),
    });
    expect(asShown(within(november).getAllByRole('listitem')[0]?.textContent ?? '')).toBe(
      `Aldi${asShown(formatPrice(1000))}`,
    );
    expect(
      screen.getAllByRole('heading', { level: 4 }).map((heading) => asShown(heading.textContent)),
    ).toEqual([
      `noviembre 2026${asShown(formatPrice(3000))}`,
      `octubre 2026${asShown(formatPrice(500))}`,
    ]);
  });

  it('says spending appears once receipts are confirmed', () => {
    renderWithProviders(<MonthlySpending months={[]} />);

    expect(screen.getByText(copy.spending.empty)).toBeInTheDocument();
  });
});
