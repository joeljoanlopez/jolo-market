import { useMyLists } from '@/features/shopping-list/application/useMyLists';

import type { ReceiptListRef } from '../../domain/receipt';

/** The lists the user owns or has joined, or `null` while they load or fail. */
export function useUserLists(): ReceiptListRef[] | null {
  const myLists = useMyLists();
  return myLists.status === 'success'
    ? myLists.lists.map((list) => ({ id: list.id, name: list.name }))
    : null;
}
