import { useState } from 'react';

import { useRecipe } from '../../application/useRecipe';
import { useRecipeEditing } from '../../application/useRecipeEditing';
import { AddToRecipeButton } from '../components/AddToRecipeButton';
import { BackToRecipeLink } from '../components/BackToRecipeLink';
import { withChosenList } from './useChosenList';

interface AddToRecipeContainerProps {
  productId: string;
  productName: string;
  recipeId: string;
}

/**
 * Adds a search result straight to the recipe of the search, with a quantity of 1 (PD-203).
 * Nothing while the recipe loads, or when the user cannot reach it: the search works as without it.
 */
export function AddToRecipeContainer({
  productId,
  productName,
  recipeId,
}: AddToRecipeContainerProps) {
  const recipe = useRecipe(recipeId);
  const editing = useRecipeEditing(recipeId);
  const [added, setAdded] = useState(false);

  if (recipe.status !== 'success') {
    return null;
  }
  return (
    <AddToRecipeButton
      productName={productName}
      recipeName={recipe.recipe.name}
      pending={editing.adding}
      added={added && !editing.adding}
      failed={editing.addError !== null}
      onAdd={() => {
        setAdded(false);
        editing.addIngredient({ type: 'product', productId, quantity: 1 }, () => {
          setAdded(true);
        });
      }}
    />
  );
}

/** The link back to the recipe of a search, keeping its list (PD-203); nothing when unreachable. */
export function BackToRecipeContainer({
  recipeId,
  listId,
}: {
  recipeId: string;
  listId: string | undefined;
}) {
  const recipe = useRecipe(recipeId);

  if (recipe.status !== 'success') {
    return null;
  }
  return (
    <BackToRecipeLink
      href={withChosenList(`/recipes/${recipeId}`, listId ?? null)}
      recipeName={recipe.recipe.name}
    />
  );
}
