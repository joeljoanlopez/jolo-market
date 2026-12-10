import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { formatPrice } from '@/features/catalog/domain/format';
import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeProductCatalog } from '@/test/FakeProductCatalog';
import { FakeReceiptsApi } from '@/test/FakeReceiptsApi';
import { FakeShoppingLists, JOAN, MARIA } from '@/test/FakeShoppingLists';
import { locationOf, renderApp } from '@/test/renderApp';

import { RECEIPTS_REFRESH_INTERVAL_MS } from '../../application/useMyReceipts';

const copy = es.receipts;

function asShown(text: string | null): string {
  return (text ?? '').replace(/\s/gu, ' ');
}

function setUp() {
  const lists = new FakeShoppingLists();
  const list = lists.seed({ name: 'Casa' });
  const receipts = new FakeReceiptsApi(lists);
  const catalog = new FakeProductCatalog();
  catalog.supermarkets = [
    { id: 'mercadona', name: 'Mercadona' },
    { id: 'aldi', name: 'Aldi' },
  ];
  return { lists, list, receipts, catalog };
}

function renderPage({ lists, receipts, catalog }: ReturnType<typeof setUp>, path = '/receipts') {
  return renderApp(path, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists,
    catalog,
    receipts,
  });
}

async function uploadAldiPhoto() {
  await userEvent.click(await screen.findByRole('button', { name: copy.upload.open }));
  await screen.findByRole('option', { name: 'Aldi' });
  await userEvent.selectOptions(screen.getByLabelText(copy.upload.supermarket), 'aldi');
  await userEvent.upload(
    screen.getByLabelText(copy.upload.photo),
    new File(['x'], 'ticket.jpg', { type: 'image/jpeg' }),
  );
  await userEvent.click(screen.getByRole('button', { name: copy.upload.submit }));
}

describe('ReceiptsPageContainer', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  it('shows my confirmed receipts and my spending (PD-185)', async () => {
    const context = setUp();
    context.receipts.seed({ status: 'confirmed', date: '2026-11-14', totalCents: 2599 });

    renderPage(context);

    expect(
      await screen.findByRole('heading', { level: 1, name: copy.page.title }),
    ).toBeInTheDocument();
    const confirmed = await screen.findByRole('list', { name: copy.confirmed.title });
    expect(asShown(confirmed.textContent)).toContain(asShown(formatPrice(2599)));
    expect(
      await screen.findByRole('heading', { level: 4, name: /noviembre 2026/u }),
    ).toBeInTheDocument();
  });

  it('opens a receipt from its row', async () => {
    const context = setUp();
    const receipt = context.receipts.seed({ status: 'draft' });
    const router = renderPage(context);

    await userEvent.click(
      await screen.findByRole('link', {
        name: copy.pending.review.replace('{{supermarket}}', 'Mercadona'),
      }),
    );

    expect(locationOf(router)).toBe(`/receipts/${receipt.id}`);
  });

  it('says whose a shared receipt is and through which list it arrives (PD-190)', async () => {
    const context = setUp();
    const joans = context.lists.seed({ name: 'Piso', owner: JOAN, members: [MARIA] });
    context.receipts.seed({ owner: JOAN, status: 'draft', linkedListIds: [joans.id] });

    renderPage(context);

    const pending = await screen.findByRole('list', { name: copy.pending.title });
    expect(within(pending).getByRole('listitem')).toHaveTextContent(
      copy.shared.byThrough.replace('{{username}}', 'joan').replace('{{lists}}', 'Piso'),
    );
  });

  it('invites to upload the first receipt when there are none', async () => {
    const context = setUp();
    renderPage(context);

    expect(await screen.findByText(copy.page.emptyTitle)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: copy.page.emptyAction }));

    expect(screen.getByLabelText(copy.upload.photo)).toBeInTheDocument();
  });

  it('uploads a photo, stays on the page and shows it being read, then as a draft (PD-65, PD-193)', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const context = setUp();
    const router = renderPage(context);

    await uploadAldiPhoto();

    const pending = await screen.findByRole('list', { name: copy.pending.title });
    await waitFor(() => {
      expect(within(pending).getByText(copy.pending.reading)).toBeInTheDocument();
    });
    expect(locationOf(router)).toBe('/receipts');
    expect(screen.queryByLabelText(copy.upload.photo)).not.toBeInTheDocument();
    expect(context.receipts.uploads).toEqual([
      { listId: null, supermarketId: 'aldi', fileName: 'ticket.jpg' },
    ]);

    const [receipt] = context.receipts.receipts.values();
    context.receipts.finishReading(receipt?.id ?? '');
    await act(() => vi.advanceTimersByTimeAsync(RECEIPTS_REFRESH_INTERVAL_MS));

    await waitFor(() => {
      expect(
        within(screen.getByRole('list', { name: copy.pending.title })).getByText(
          copy.pending.draft,
        ),
      ).toBeInTheDocument();
    });
  });

  it('shows the failure of an upload and keeps the form', async () => {
    const context = setUp();
    context.receipts.changeError = new Error('offline');
    renderPage(context);

    await uploadAldiPhoto();

    expect(await screen.findByText(copy.upload.errors.failed)).toBeInTheDocument();
    expect(screen.getByLabelText(copy.upload.photo)).toBeInTheDocument();
  });

  it('offers to retry when the receipts cannot be loaded', async () => {
    const context = setUp();
    const failing = vi.spyOn(context.receipts, 'myReceipts').mockRejectedValue(new Error('down'));
    renderPage(context);

    const retry = await screen.findByRole('button', { name: copy.page.retry });
    failing.mockRestore();
    await userEvent.click(retry);

    expect(await screen.findByText(copy.page.emptyTitle)).toBeInTheDocument();
  });
});

describe('ReceiptsPageContainer with ?list= (PD-189)', () => {
  it('shows only the receipts and spending of that list, with its name and a way back to all', async () => {
    const context = setUp();
    context.receipts.seed({
      status: 'confirmed',
      date: '2026-11-14',
      totalCents: 1000,
      linkedListIds: [context.list.id],
    });
    context.receipts.seed({ status: 'confirmed', date: '2026-10-02', totalCents: 2000 });
    const router = renderPage(context, `/receipts?list=${context.list.id}`);

    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: copy.page.listTitle.replace('{{list}}', 'Casa'),
      }),
    ).toBeInTheDocument();
    const confirmed = await screen.findByRole('list', { name: copy.confirmed.title });
    expect(within(confirmed).getAllByRole('listitem')).toHaveLength(1);
    expect(asShown(confirmed.textContent)).toContain(asShown(formatPrice(1000)));
    expect(
      await screen.findByRole('heading', { level: 4, name: /noviembre 2026/u }),
    ).toBeInTheDocument();
    expect(screen.queryByRole('heading', { level: 4, name: /octubre 2026/u })).toBeNull();

    await userEvent.click(screen.getByRole('link', { name: copy.page.all }));
    expect(locationOf(router)).toBe('/receipts');
  });

  it('opens a receipt keeping the list', async () => {
    const context = setUp();
    const receipt = context.receipts.seed({ status: 'draft', linkedListIds: [context.list.id] });
    const router = renderPage(context, `/receipts?list=${context.list.id}`);

    await userEvent.click(
      await screen.findByRole('link', {
        name: copy.pending.review.replace('{{supermarket}}', 'Mercadona'),
      }),
    );

    expect(locationOf(router)).toBe(`/receipts/${receipt.id}?list=${context.list.id}`);
  });

  it('links an upload to the list at once', async () => {
    const context = setUp();
    renderPage(context, `/receipts?list=${context.list.id}`);

    await uploadAldiPhoto();

    await waitFor(() => {
      expect(context.receipts.uploads).toEqual([
        { listId: context.list.id, supermarketId: 'aldi', fileName: 'ticket.jpg' },
      ]);
    });
    expect(
      await within(await screen.findByRole('list', { name: copy.pending.title })).findByText(
        copy.pending.reading,
      ),
    ).toBeInTheDocument();
  });

  it('shows a not-found state for a list the user is not in', async () => {
    const context = setUp();
    renderPage(context, '/receipts?list=list-unknown');

    expect(
      await screen.findByRole('heading', { level: 1, name: copy.page.listNotFoundTitle }),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: copy.page.all })).toHaveAttribute('href', '/receipts');
    expect(screen.queryByRole('button', { name: copy.upload.open })).toBeNull();
  });
});
