/** TanStack Query keys of the recipes, shared by every hook that reads or changes them. */
export const recipeKeys = {
  all: ['recipes'] as const,
  book: ['recipes', 'book'] as const,
  detail: (recipeId: string) => ['recipes', 'detail', recipeId] as const,
};
