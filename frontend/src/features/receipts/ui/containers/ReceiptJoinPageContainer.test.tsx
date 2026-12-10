import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeReceiptsApi } from '@/test/FakeReceiptsApi';
import { JOAN } from '@/test/FakeShoppingLists';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.receipts;

function renderPath(receipts: FakeReceiptsApi, path: string) {
  return renderApp(path, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: receipts.lists,
    receipts,
  });
}

describe('ReceiptJoinPageContainer (/receipts/join/:token)', () => {
  it('follows the receipt and opens it (PD-182)', async () => {
    const receipts = new FakeReceiptsApi();
    const receipt = receipts.seed({ owner: JOAN });
    const router = renderPath(receipts, `/receipts/join/${receipt.shareToken}`);

    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: copy.review.title.replace('{{supermarket}}', 'Mercadona'),
      }),
    ).toBeVisible();
    expect(locationOf(router)).toBe(`/receipts/${receipt.id}`);
    expect(receipt.recipients).toEqual([receipts.currentUser]);
  });

  it('opens my own receipt without following it (PD-182)', async () => {
    const receipts = new FakeReceiptsApi();
    const receipt = receipts.seed();
    const router = renderPath(receipts, `/receipts/join/${receipt.shareToken}`);

    await waitFor(() => {
      expect(locationOf(router)).toBe(`/receipts/${receipt.id}`);
    });
    expect(receipt.recipients).toEqual([]);
  });

  it('says an unknown or regenerated link does not work', async () => {
    const receipts = new FakeReceiptsApi();
    renderPath(receipts, '/receipts/join/unknown');

    expect(
      await screen.findByRole('heading', { level: 1, name: copy.join.invalidTitle }),
    ).toBeVisible();
    expect(screen.getByRole('link', { name: copy.join.back })).toHaveAttribute('href', '/receipts');
  });

  it('offers to retry when joining fails', async () => {
    const receipts = new FakeReceiptsApi();
    const receipt = receipts.seed({ owner: JOAN });
    receipts.changeError = new Error('offline');
    const router = renderPath(receipts, `/receipts/join/${receipt.shareToken}`);

    const retry = await screen.findByRole('button', { name: copy.join.retry });
    receipts.changeError = null;
    await userEvent.click(retry);

    await waitFor(() => {
      expect(locationOf(router)).toBe(`/receipts/${receipt.id}`);
    });
  });
});

describe('old receipt URL (PD-188)', () => {
  it('redirects /lists/:listId/receipts/:receiptId to /receipts/:receiptId', async () => {
    const receipts = new FakeReceiptsApi();
    const receipt = receipts.seed();
    const router = renderPath(receipts, `/lists/list-1/receipts/${receipt.id}`);

    await waitFor(() => {
      expect(locationOf(router)).toBe(`/receipts/${receipt.id}`);
    });
    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: copy.review.title.replace('{{supermarket}}', 'Mercadona'),
      }),
    ).toBeVisible();
  });
});
