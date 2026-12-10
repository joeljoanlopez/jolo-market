import { useMutation, useQueryClient } from '@tanstack/react-query';

import { ValidationError } from '@/shared/http/errors';

import { receiptKeys } from './queryKeys';
import type { LineChanges, NewLine, ReceiptChanges } from './ReceiptsApi';
import { useReceiptsApi } from './receiptsApiContext';

/** `invalid`: the API refused the data (422), such as confirming without date or total; `failed`: anything else. */
export type EditError = 'invalid' | 'failed';

type Edit =
  | { type: 'update'; changes: ReceiptChanges }
  | { type: 'addLine'; line: NewLine }
  | { type: 'updateLine'; lineId: string; changes: LineChanges }
  | { type: 'removeLine'; lineId: string }
  | { type: 'link'; lineId: string; productId: string }
  | { type: 'unlink'; lineId: string }
  | { type: 'confirm' };

export interface ReceiptEditing {
  update: (changes: ReceiptChanges) => void;
  addLine: (line: NewLine, onDone?: () => void) => void;
  updateLine: (lineId: string, changes: LineChanges) => void;
  removeLine: (lineId: string) => void;
  /** Accepts the suggestion, or links the product picked in the search (PD-67). */
  link: (lineId: string, productId: string) => void;
  unlink: (lineId: string) => void;
  confirm: (onDone?: () => void) => void;
  pending: boolean;
  error: EditError | null;
}

/** The review of a receipt (PD-184): every edit reloads it, the receipts and the spending. */
export function useReceiptEditing(receiptId: string): ReceiptEditing {
  const api = useReceiptsApi();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: async (edit: Edit): Promise<void> => {
      switch (edit.type) {
        case 'update':
          return api.updateReceipt(receiptId, edit.changes);
        case 'addLine':
          await api.addLine(receiptId, edit.line);
          return;
        case 'updateLine':
          return api.updateLine(receiptId, edit.lineId, edit.changes);
        case 'removeLine':
          return api.removeLine(receiptId, edit.lineId);
        case 'link':
          return api.linkLine(receiptId, edit.lineId, edit.productId);
        case 'unlink':
          return api.unlinkLine(receiptId, edit.lineId);
        case 'confirm':
          return api.confirmReceipt(receiptId);
      }
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: receiptKeys.all }),
  });

  const run = (edit: Edit, onDone?: () => void) => {
    mutation.mutate(edit, {
      onSuccess: () => {
        onDone?.();
      },
    });
  };

  return {
    update: (changes) => {
      run({ type: 'update', changes });
    },
    addLine: (line, onDone) => {
      run({ type: 'addLine', line }, onDone);
    },
    updateLine: (lineId, changes) => {
      run({ type: 'updateLine', lineId, changes });
    },
    removeLine: (lineId) => {
      run({ type: 'removeLine', lineId });
    },
    link: (lineId, productId) => {
      run({ type: 'link', lineId, productId });
    },
    unlink: (lineId) => {
      run({ type: 'unlink', lineId });
    },
    confirm: (onDone) => {
      run({ type: 'confirm' }, onDone);
    },
    pending: mutation.isPending,
    error:
      mutation.error === null
        ? null
        : mutation.error instanceof ValidationError
          ? 'invalid'
          : 'failed',
  };
}
