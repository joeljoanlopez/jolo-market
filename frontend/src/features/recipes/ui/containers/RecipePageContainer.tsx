import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router';

import { AddItemForm } from '@/features/shopping-list/ui/components/AddItemForm';
import { useAddItemForm } from '@/features/shopping-list/ui/containers/useAddItemForm';
import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import { useRecipe } from '../../application/useRecipe';
import { useRecipeEditing, type RecipeEditError } from '../../application/useRecipeEditing';
import { hasRoomForIngredients, type Recipe } from '../../domain/recipe';
import { IngredientRow } from '../components/IngredientRow';
import { RecipeHeader } from '../components/RecipeHeader';
import { RecipeNotFound } from '../components/RecipeNotFound';

/** `/recipes/:recipeId`: an open recipe, kept up to date while it is on screen (PD-174). */
export function RecipePageContainer() {
  const { t } = useTranslation();
  const { recipeId = '' } = useParams();
  const state = useRecipe(recipeId);

  switch (state.status) {
    case 'loading':
      return (
        <div role="status">
          <Text tone="muted">{t('recipes.page.loading')}</Text>
        </div>
      );
    case 'notFound':
      return <RecipeNotFound />;
    case 'error':
      return (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('recipes.page.loadFailed')}</Text>
          <Button variant="secondary" onClick={state.retry}>
            {t('recipes.page.retry')}
          </Button>
        </div>
      );
    case 'success':
      return <OpenRecipe recipe={state.recipe} />;
  }
}

function OpenRecipe({ recipe }: { recipe: Recipe }) {
  const { t } = useTranslation();
  const editing = useRecipeEditing(recipe.id);
  // A recipe has no search page to come back to, so its suggestions have no "see all" (PD-177).
  const addition = useAddItemForm(null);
  const editErrors = (prefix: 'rename' | 'add'): Record<RecipeEditError, string> => ({
    invalid: t(`recipes.${prefix}.invalid`),
    failed: t(`recipes.${prefix}.failed`),
  });

  return (
    <section className="flex flex-col gap-6">
      <RecipeHeader
        name={recipe.name}
        ownerUsername={recipe.owner.username}
        bookHref="/recipes"
        renaming={editing.renaming}
        renameError={
          editing.renameError === null ? null : editErrors('rename')[editing.renameError]
        }
        onRename={editing.rename}
      />
      {hasRoomForIngredients(recipe.ingredients) ? (
        <AddItemForm
          {...addition.form}
          textLabel={t('recipes.add.text')}
          pending={editing.adding}
          error={editing.addError === null ? null : editErrors('add')[editing.addError]}
          onSubmit={() => {
            editing.addIngredient(
              { type: 'text', text: addition.form.text, quantity: addition.quantity },
              addition.reset,
            );
          }}
          onPickProduct={(product) => {
            editing.addIngredient(
              { type: 'product', productId: product.id, quantity: addition.quantity },
              addition.reset,
            );
          }}
        />
      ) : (
        <Text tone="muted">{t('recipes.add.full')}</Text>
      )}
      {editing.changeFailed ? <Alert>{t('recipes.ingredients.changeFailed')}</Alert> : null}
      <Card variant="elevated" className="flex flex-col gap-1 p-3">
        <Text as="h2" size="lg" weight="bold">
          {t('recipes.ingredients.title')}
        </Text>
        {recipe.ingredients.length === 0 ? (
          <Text tone="muted">{t('recipes.ingredients.empty')}</Text>
        ) : (
          <ul
            aria-label={t('recipes.ingredients.title')}
            className="flex flex-col divide-y divide-border"
          >
            {recipe.ingredients.map((ingredient) => (
              <IngredientRow
                key={ingredient.id}
                ingredient={ingredient}
                pending={editing.changing}
                onQuantityChange={(quantity) => {
                  editing.changeQuantity(ingredient.id, quantity);
                }}
                onRemove={() => {
                  editing.removeIngredient(ingredient.id);
                }}
              />
            ))}
          </ul>
        )}
      </Card>
    </section>
  );
}
