import { act, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { FakeReceiptsApi } from '@/test/FakeReceiptsApi';
import { JOAN, MARIA } from '@/test/FakeShoppingLists';
import { renderHookWithReceipts } from '@/test/renderHookWithReceipts';

import { RECEIPTS_REFRESH_INTERVAL_MS, useMyReceipts, useSpending } from './useMyReceipts';

describe('useMyReceipts', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  it('loads the pending and confirmed receipts the user reaches, own and shared', async () => {
    const api = new FakeReceiptsApi();
    api.seed({ status: 'confirmed', date: '2026-11-14', totalCents: 100 });
    api.seed({ status: 'draft', owner: JOAN, recipients: [MARIA] });
    api.seed({ status: 'draft', owner: JOAN });

    const { result } = renderHookWithReceipts(() => useMyReceipts(null), api);

    await waitFor(() => {
      expect(result.current.status).toBe('success');
    });
    expect(result.current).toMatchObject({
      receipts: {
        pending: [{ status: 'draft', owner: { username: 'joan' } }],
        confirmed: [{ status: 'confirmed', owner: { username: 'maria' } }],
      },
    });
  });

  it('loads only the receipts linked to a list', async () => {
    const api = new FakeReceiptsApi();
    const list = api.lists.seed();
    const linked = api.seed({ linkedListIds: [list.id] });
    api.seed();

    const { result } = renderHookWithReceipts(() => useMyReceipts(list.id), api);

    await waitFor(() => {
      expect(result.current).toMatchObject({
        status: 'success',
        receipts: { pending: [{ id: linked.id }] },
      });
    });
    expect(result.current.status === 'success' && result.current.receipts.pending).toHaveLength(1);
  });

  it('is not found for a list the user is not in', async () => {
    const api = new FakeReceiptsApi();

    const { result } = renderHookWithReceipts(() => useMyReceipts('list-9'), api);

    await waitFor(() => {
      expect(result.current.status).toBe('notFound');
    });
  });

  it('polls every 5 s while a receipt is being read, and stops when none is (PD-190)', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const api = new FakeReceiptsApi();
    const reading = api.seed({ status: 'reading' });
    const { result } = renderHookWithReceipts(() => useMyReceipts(null), api);
    await waitFor(() => {
      expect(result.current.status).toBe('success');
    });

    api.finishReading(reading.id);
    await act(() => vi.advanceTimersByTimeAsync(RECEIPTS_REFRESH_INTERVAL_MS));

    await waitFor(() => {
      expect(result.current).toMatchObject({ receipts: { pending: [{ status: 'draft' }] } });
    });
    const reads = api.reads;
    await act(() => vi.advanceTimersByTimeAsync(RECEIPTS_REFRESH_INTERVAL_MS * 3));
    expect(api.reads).toBe(reads);
  });
});

describe('useSpending', () => {
  it('loads the personal spending per month', async () => {
    const api = new FakeReceiptsApi();
    api.seed({ status: 'confirmed', date: '2026-11-14', totalCents: 2599 });

    const { result } = renderHookWithReceipts(() => useSpending(null, false), api);

    await waitFor(() => {
      expect(result.current).toMatchObject({
        status: 'success',
        months: [{ month: '2026-11', totalCents: 2599 }],
      });
    });
  });

  it('loads the spending of a list', async () => {
    const api = new FakeReceiptsApi();
    const list = api.lists.seed();
    api.seed({
      status: 'confirmed',
      date: '2026-11-14',
      totalCents: 500,
      linkedListIds: [list.id],
    });
    api.seed({ status: 'confirmed', date: '2026-11-15', totalCents: 2599 });

    const { result } = renderHookWithReceipts(() => useSpending(list.id, false), api);

    await waitFor(() => {
      expect(result.current).toMatchObject({ status: 'success', months: [{ totalCents: 500 }] });
    });
  });
});
