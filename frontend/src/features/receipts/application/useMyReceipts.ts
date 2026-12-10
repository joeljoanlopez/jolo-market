import { useQuery } from '@tanstack/react-query';

import { NotFoundError } from '@/shared/http/errors';

import { isReadingAny, type MonthlySpending, type MyReceipts } from '../domain/receipt';
import { receiptKeys } from './queryKeys';
import { useReceiptsApi } from './receiptsApiContext';

/** While a receipt is being read, the receipts are asked again within this delay (PD-65, PD-190). */
export const RECEIPTS_REFRESH_INTERVAL_MS = 5000;

export type MyReceiptsState =
  | { status: 'loading' }
  | { status: 'notFound' }
  | { status: 'error'; retry: () => void }
  | { status: 'success'; receipts: MyReceipts };

export type SpendingState =
  | { status: 'loading' }
  | { status: 'notFound' }
  | { status: 'error'; retry: () => void }
  | { status: 'success'; months: MonthlySpending[] };

/**
 * The receipts the user reaches, or with a list those linked to it (PD-189, PD-190). It polls only
 * while one of them is still being read; a list the user is not in is `notFound`.
 */
export function useMyReceipts(listId: string | null): MyReceiptsState {
  const api = useReceiptsApi();
  const query = useQuery({
    queryKey: receiptKeys.mine(listId),
    queryFn: ({ signal }) => api.myReceipts(listId, { signal }),
    refetchInterval: (current) =>
      current.state.data !== undefined && isReadingAny(current.state.data.pending)
        ? RECEIPTS_REFRESH_INTERVAL_MS
        : false,
    refetchIntervalInBackground: false,
    retry: (failures, error) => !(error instanceof NotFoundError) && failures < 3,
  });

  if (query.error instanceof NotFoundError) {
    return { status: 'notFound' };
  }
  if (query.data !== undefined) {
    return { status: 'success', receipts: query.data };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'loading' };
}

/** The personal spending per month, or the spending of a list (PD-185). It polls while `polling`, like the receipts. */
export function useSpending(listId: string | null, polling: boolean): SpendingState {
  const api = useReceiptsApi();
  const query = useQuery({
    queryKey: receiptKeys.spending(listId),
    queryFn: ({ signal }) => api.spending(listId, { signal }),
    refetchInterval: polling ? RECEIPTS_REFRESH_INTERVAL_MS : false,
    refetchIntervalInBackground: false,
    retry: (failures, error) => !(error instanceof NotFoundError) && failures < 3,
  });

  if (query.error instanceof NotFoundError) {
    return { status: 'notFound' };
  }
  if (query.data !== undefined) {
    return { status: 'success', months: query.data };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'loading' };
}
