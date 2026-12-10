/**
 * TanStack Query keys of receipts, shared by every hook that reads or changes them. A change
 * reloads everything under `all`: a receipt shows in the user's receipts, in those of its lists
 * and in the spending.
 */
export const receiptKeys = {
  all: ['receipts'] as const,
  mine: (listId: string | null) => ['receipts', 'mine', listId ?? 'all'] as const,
  spending: (listId: string | null) => ['receipts', 'spending', listId ?? 'all'] as const,
  detail: (receiptId: string) => ['receipts', 'receipt', receiptId] as const,
  /** Not under `all`: reloading after a join must not join again. */
  join: (shareToken: string) => ['receipt-join', shareToken] as const,
};
