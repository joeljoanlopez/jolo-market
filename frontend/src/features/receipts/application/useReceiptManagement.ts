import { useMutation, useQueryClient } from '@tanstack/react-query';

import { receiptKeys } from './queryKeys';
import { useReceiptsApi } from './receiptsApiContext';

export type ReceiptAction =
  'regenerateLink' | 'removeRecipient' | 'delete' | 'leave' | 'duplicate' | 'reread';

type ReceiptCommand =
  | { action: 'regenerateLink' }
  | { action: 'removeRecipient'; userId: string }
  | { action: 'delete' }
  | { action: 'leave' }
  | { action: 'duplicate' }
  | { action: 'reread' };

export interface ReceiptManagement {
  /** Owner: a new secret link; the old one stops working, recipients stay (PD-184). */
  regenerateLink: () => void;
  /** Owner. */
  removeRecipient: (userId: string) => void;
  /** Owner: removes the receipt for everyone (PD-184); `onDone` runs once it is gone. */
  deleteReceipt: (onDone: () => void) => void;
  /** Recipient by link (PD-182); `onDone` runs once the user stopped following it. */
  leaveReceipt: (onDone: () => void) => void;
  /** Anyone who reaches it (PD-186); `onDone` gets the id of the copy. */
  duplicate: (onDone: (copyId: string) => void) => void;
  /** Whoever can edit a draft has its photo read again (PD-234, PD-235); `onDone` runs once it is being read. */
  reread: (onDone: () => void) => void;
  pending: boolean;
  failedAction: ReceiptAction | null;
}

/** Sharing and lifetime of a receipt: link, recipients, delete, leave, duplicate and re-read. One at a time. */
export function useReceiptManagement(receiptId: string): ReceiptManagement {
  const api = useReceiptsApi();
  const queryClient = useQueryClient();
  const key = receiptKeys.detail(receiptId);

  const mutation = useMutation({
    mutationFn: async (command: ReceiptCommand): Promise<string | null> => {
      switch (command.action) {
        case 'regenerateLink':
          await api.regenerateShareToken(receiptId);
          return null;
        case 'removeRecipient':
          await api.removeRecipient(receiptId, command.userId);
          return null;
        case 'delete':
          await api.deleteReceipt(receiptId);
          return null;
        case 'leave':
          await api.leaveReceipt(receiptId);
          return null;
        case 'duplicate':
          return api.duplicateReceipt(receiptId);
        case 'reread':
          await api.rereadReceipt(receiptId);
          return null;
      }
    },
    onSettled: (_result, _error, command) =>
      // After a delete or a leave the receipt is gone for this user: reading it would be a 404.
      queryClient.invalidateQueries({
        queryKey: receiptKeys.all,
        predicate: (query) =>
          (command.action !== 'delete' && command.action !== 'leave') ||
          query.queryKey[1] !== key[1] ||
          query.queryKey[2] !== key[2],
      }),
  });

  const run = (command: ReceiptCommand, onDone?: (result: string | null) => void) => {
    mutation.mutate(command, {
      onSuccess: (result) => {
        onDone?.(result);
        if (command.action === 'delete' || command.action === 'leave') {
          queryClient.removeQueries({ queryKey: key });
        }
      },
    });
  };

  return {
    regenerateLink: () => {
      run({ action: 'regenerateLink' });
    },
    removeRecipient: (userId) => {
      run({ action: 'removeRecipient', userId });
    },
    deleteReceipt: (onDone) => {
      run({ action: 'delete' }, onDone);
    },
    leaveReceipt: (onDone) => {
      run({ action: 'leave' }, onDone);
    },
    duplicate: (onDone) => {
      run({ action: 'duplicate' }, (copyId) => {
        if (copyId !== null) {
          onDone(copyId);
        }
      });
    },
    reread: (onDone) => {
      run({ action: 'reread' }, onDone);
    },
    pending: mutation.isPending,
    failedAction: mutation.isError ? mutation.variables.action : null,
  };
}
