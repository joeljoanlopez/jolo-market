import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { receiptKeys } from './queryKeys';
import { useReceiptsApi } from './receiptsApiContext';

export interface ReceiptLinks {
  /** Owner: shares the receipt with the members of one of their lists (PD-183). */
  link: (listId: string) => void;
  unlink: (listId: string) => void;
  /**
   * The linked list ids with the change being saved already applied, so a toggle shows the
   * user's choice at once instead of waiting for the reload.
   */
  shown: (linkedListIds: readonly string[]) => ReadonlySet<string>;
  pending: boolean;
  failed: boolean;
}

/** The lists an owner shares a receipt with. The receipt, the receipts and the spending reload after each change. */
export function useReceiptLinks(receiptId: string): ReceiptLinks {
  const api = useReceiptsApi();
  const queryClient = useQueryClient();
  // Set in the click itself: the mutation turns pending a tick later, and a controlled checkbox
  // would flip back in between.
  const [saving, setSaving] = useState<{ listId: string; linked: boolean } | null>(null);
  const mutation = useMutation({
    mutationFn: ({ listId, linked }: { listId: string; linked: boolean }) =>
      linked ? api.linkToList(receiptId, listId) : api.unlinkFromList(receiptId, listId),
    onSettled: async () => {
      await queryClient.invalidateQueries({ queryKey: receiptKeys.all });
      setSaving(null);
    },
  });

  return {
    link: (listId) => {
      setSaving({ listId, linked: true });
      mutation.mutate({ listId, linked: true });
    },
    unlink: (listId) => {
      setSaving({ listId, linked: false });
      mutation.mutate({ listId, linked: false });
    },
    shown: (linkedListIds) => {
      const ids = new Set(linkedListIds);
      if (saving !== null) {
        const { listId, linked } = saving;
        if (linked) {
          ids.add(listId);
        } else {
          ids.delete(listId);
        }
      }
      return ids;
    },
    pending: saving !== null || mutation.isPending,
    failed: mutation.isError,
  };
}
