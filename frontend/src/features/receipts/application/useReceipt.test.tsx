import { act, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { FakeReceiptsApi } from '@/test/FakeReceiptsApi';
import { JOAN, MARIA } from '@/test/FakeShoppingLists';
import { renderHookWithReceipts } from '@/test/renderHookWithReceipts';

import { useMyReceipts } from './useMyReceipts';
import { useJoinReceipt, useReceipt } from './useReceipt';
import { useReceiptEditing } from './useReceiptEditing';
import { useUploadReceipt } from './useUploadReceipt';

describe('useReceipt', () => {
  it('loads a receipt, and is not found for one the user cannot reach', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed({ totalCents: 500 });

    const found = renderHookWithReceipts(() => useReceipt(receipt.id), api);
    const missing = renderHookWithReceipts(() => useReceipt('receipt-unknown'), api);

    await waitFor(() => {
      expect(found.result.current).toMatchObject({
        status: 'success',
        receipt: { totalCents: 500, role: 'owner' },
      });
    });
    await waitFor(() => {
      expect(missing.result.current.status).toBe('notFound');
    });
  });
});

describe('useUploadReceipt', () => {
  it('uploads the photo and reloads the receipts', async () => {
    const api = new FakeReceiptsApi();
    const { result } = renderHookWithReceipts(
      () => ({ upload: useUploadReceipt(null), mine: useMyReceipts(null) }),
      api,
    );
    await waitFor(() => {
      expect(result.current.mine.status).toBe('success');
    });

    act(() => {
      result.current.upload.upload('aldi', new File(['x'], 'ticket.jpg'));
    });

    await waitFor(() => {
      expect(result.current.mine).toMatchObject({ receipts: { pending: [{ status: 'reading' }] } });
    });
    expect(api.uploads).toEqual([{ listId: null, supermarketId: 'aldi', fileName: 'ticket.jpg' }]);
    expect(result.current.upload.error).toBeNull();
  });

  it('links the new receipt to the list it was uploaded from (PD-189)', async () => {
    const api = new FakeReceiptsApi();
    const list = api.lists.seed();
    const { result } = renderHookWithReceipts(() => useUploadReceipt(list.id), api);
    let uploaded = null as string | null;

    act(() => {
      result.current.upload('aldi', new File(['x'], 'ticket.jpg'), (id) => {
        uploaded = id;
      });
    });

    await waitFor(() => {
      expect(uploaded).not.toBeNull();
    });
    expect(api.receipts.get(uploaded ?? '')?.linkedListIds).toEqual([list.id]);
  });

  it('reports a failed upload', async () => {
    const api = new FakeReceiptsApi();
    api.changeError = new Error('offline');
    const { result } = renderHookWithReceipts(() => useUploadReceipt(null), api);

    act(() => {
      result.current.upload('aldi', new File(['x'], 'ticket.jpg'));
    });

    await waitFor(() => {
      expect(result.current.error).toBe('failed');
    });
  });
});

describe('useReceiptEditing', () => {
  it('sends each edit and reloads the receipt', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed();
    const { result } = renderHookWithReceipts(
      () => ({ editing: useReceiptEditing(receipt.id), view: useReceipt(receipt.id) }),
      api,
    );

    act(() => {
      result.current.editing.update({ date: '2026-11-14', totalCents: 300 });
    });
    await waitFor(() => {
      expect(result.current.view).toMatchObject({
        receipt: { date: '2026-11-14', totalCents: 300 },
      });
    });

    act(() => {
      result.current.editing.addLine({
        kind: 'product',
        text: 'PAN',
        unit: 'units',
        quantity: 1,
        amountCents: 300,
      });
    });
    await waitFor(() => {
      expect(result.current.view).toMatchObject({ receipt: { differenceCents: 0 } });
    });

    act(() => {
      result.current.editing.confirm();
    });
    await waitFor(() => {
      expect(result.current.view).toMatchObject({ receipt: { status: 'confirmed' } });
    });
    expect(api.calls).toEqual([
      'update {"date":"2026-11-14","totalCents":300}',
      'add PAN',
      `confirm ${receipt.id}`,
    ]);
  });

  it('tells a receipt that cannot be confirmed from a failed edit', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed();
    const { result } = renderHookWithReceipts(() => useReceiptEditing(receipt.id), api);

    act(() => {
      result.current.confirm();
    });
    await waitFor(() => {
      expect(result.current.error).toBe('invalid');
    });

    api.changeError = new Error('offline');
    act(() => {
      result.current.removeLine('line-x');
    });
    await waitFor(() => {
      expect(result.current.error).toBe('failed');
    });
  });
});

describe('useJoinReceipt', () => {
  it('follows the receipt of a share link and gives its id (PD-182)', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed({ owner: JOAN });

    const { result } = renderHookWithReceipts(() => useJoinReceipt(receipt.shareToken), api);

    await waitFor(() => {
      expect(result.current).toEqual({ status: 'joined', receiptId: receipt.id });
    });
    expect(receipt.recipients.map((user) => user.id)).toEqual([MARIA.id]);
  });

  it('is invalid for an unknown link', async () => {
    const api = new FakeReceiptsApi();

    const { result } = renderHookWithReceipts(() => useJoinReceipt('unknown'), api);

    await waitFor(() => {
      expect(result.current.status).toBe('invalid');
    });
  });
});
