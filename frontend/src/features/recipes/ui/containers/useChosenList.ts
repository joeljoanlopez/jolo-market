import { useSearchParams } from 'react-router';

import { useMyLists } from '@/features/shopping-list/application/useMyLists';

import type { RecipeListRef } from '../../domain/recipe';

export const LIST_PARAM = 'list';

/** The lists the user owns or has joined ("My lists"), or `null` while they load or fail. */
export function useUserLists(): RecipeListRef[] | null {
  const myLists = useMyLists();
  return myLists.status === 'success'
    ? myLists.lists.map((list) => ({ id: list.id, name: list.name }))
    : null;
}

/**
 * The list named by `?list=` (PD-138), or `null` when there is none or the user is not in it, in
 * which case the page works as without it (PD-82).
 */
export function useChosenList(): string | null {
  const [searchParams] = useSearchParams();
  const requested = searchParams.get(LIST_PARAM);
  const lists = useUserLists();
  if (requested === null || lists === null) {
    return null;
  }
  return lists.some((list) => list.id === requested) ? requested : null;
}

/** A recipe-book path that keeps the chosen list (PD-178). */
export function withChosenList(path: string, listId: string | null): string {
  return listId === null
    ? path
    : `${path}?${new URLSearchParams({ [LIST_PARAM]: listId }).toString()}`;
}
