import { act, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { FakeReceiptsApi } from '@/test/FakeReceiptsApi';
import { JOAN, MARIA } from '@/test/FakeShoppingLists';
import { renderHookWithReceipts } from '@/test/renderHookWithReceipts';

import { useReceipt } from './useReceipt';
import { useReceiptLinks } from './useReceiptLinks';
import { useReceiptManagement } from './useReceiptManagement';

describe('useReceiptManagement', () => {
  it('regenerates the link and removes a recipient, reloading the receipt', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed({ recipients: [JOAN] });
    const { result } = renderHookWithReceipts(
      () => ({ management: useReceiptManagement(receipt.id), view: useReceipt(receipt.id) }),
      api,
    );
    await waitFor(() => {
      expect(result.current.view.status).toBe('success');
    });
    const before = receipt.shareToken;

    act(() => {
      result.current.management.regenerateLink();
    });
    await waitFor(() => {
      expect(result.current.view).toMatchObject({ receipt: { shareToken: receipt.shareToken } });
    });
    expect(receipt.shareToken).not.toBe(before);

    act(() => {
      result.current.management.removeRecipient(JOAN.id);
    });
    await waitFor(() => {
      expect(result.current.view).toMatchObject({ receipt: { recipients: [] } });
    });
  });

  it('runs onDone once the owner deleted the receipt', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed();
    const { result } = renderHookWithReceipts(() => useReceiptManagement(receipt.id), api);
    let done = false;

    act(() => {
      result.current.deleteReceipt(() => {
        done = true;
      });
    });

    await waitFor(() => {
      expect(done).toBe(true);
    });
    expect(api.receipts.has(receipt.id)).toBe(false);
  });

  it('lets a recipient stop following the receipt', async () => {
    const api = new FakeReceiptsApi();
    api.currentUser = JOAN;
    const receipt = api.seed({ owner: MARIA, recipients: [JOAN] });
    const { result } = renderHookWithReceipts(() => useReceiptManagement(receipt.id), api);
    let done = false;

    act(() => {
      result.current.leaveReceipt(() => {
        done = true;
      });
    });

    await waitFor(() => {
      expect(done).toBe(true);
    });
    expect(receipt.recipients).toEqual([]);
  });

  it('gives the id of the copy after duplicating (PD-186)', async () => {
    const api = new FakeReceiptsApi();
    api.currentUser = JOAN;
    const receipt = api.seed({ owner: MARIA, recipients: [JOAN] });
    const { result } = renderHookWithReceipts(() => useReceiptManagement(receipt.id), api);
    let copyId = null as string | null;

    act(() => {
      result.current.duplicate((id) => {
        copyId = id;
      });
    });

    await waitFor(() => {
      expect(copyId).not.toBeNull();
    });
    expect(api.receipts.get(copyId ?? '')).toMatchObject({
      owner: JOAN,
      duplicatedFrom: receipt.id,
    });
  });

  it('names the action that failed', async () => {
    const api = new FakeReceiptsApi();
    const receipt = api.seed({ status: 'reading' });
    const { result } = renderHookWithReceipts(() => useReceiptManagement(receipt.id), api);

    act(() => {
      result.current.duplicate(() => undefined);
    });

    await waitFor(() => {
      expect(result.current.failedAction).toBe('duplicate');
    });
  });
});

describe('useReceiptLinks', () => {
  it('links and unlinks a list, showing the choice at once', async () => {
    const api = new FakeReceiptsApi();
    const list = api.lists.seed();
    const receipt = api.seed();
    const { result } = renderHookWithReceipts(() => useReceiptLinks(receipt.id), api);

    act(() => {
      result.current.link(list.id);
    });
    expect(result.current.shown([]).has(list.id)).toBe(true);
    await waitFor(() => {
      expect(receipt.linkedListIds).toEqual([list.id]);
    });

    act(() => {
      result.current.unlink(list.id);
    });
    await waitFor(() => {
      expect(receipt.linkedListIds).toEqual([]);
    });
    await waitFor(() => {
      expect(result.current.pending).toBe(false);
    });
    expect(result.current.failed).toBe(false);
  });
});
