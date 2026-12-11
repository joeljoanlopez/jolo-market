import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';

import { AddItemForm } from '@/features/shopping-list/ui/components/AddItemForm';
import { useAddItemForm } from '@/features/shopping-list/ui/containers/useAddItemForm';
import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { OptionsSheet } from '@/shared/ui/organisms/OptionsSheet/OptionsSheet';
import { ListTogglesPanel } from '@/shared/ui/organisms/ListTogglesPanel/ListTogglesPanel';
import { RecipientsPanel } from '@/shared/ui/organisms/RecipientsPanel/RecipientsPanel';
import { ShareLinkField } from '@/shared/ui/organisms/ShareLinkField/ShareLinkField';
import { SharingActions } from '@/shared/ui/organisms/SharingActions/SharingActions';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

import { useRecipe } from '../../application/useRecipe';
import { useRecipeEditing, type RecipeEditError } from '../../application/useRecipeEditing';
import { useAddRecipeToList } from '../../application/useAddRecipeToList';
import { useRecipeLinks } from '../../application/useRecipeLinks';
import { useRecipeManagement } from '../../application/useRecipeManagement';
import {
  hasRoomForIngredients,
  recipeJoinPath,
  recipeSearchPath,
  type Recipe,
} from '../../domain/recipe';
import { AddToListPanel } from '../components/AddToListPanel';
import { IngredientRow } from '../components/IngredientRow';
import { RecipeHeader } from '../components/RecipeHeader';
import { RecipeNotFound } from '../components/RecipeNotFound';
import { useChosenList, useUserLists, withChosenList } from './useChosenList';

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
  const management = useRecipeManagement(recipe.id);
  const shareLink = useShareLink(recipe);
  const links = useRecipeLinks(recipe.id);
  const userLists = useUserLists();
  const chosenList = useChosenList();
  const addition = useAddItemForm((text) => recipeSearchPath(text, recipe.id, chosenList));
  const [pickedList, setPickedList] = useState<string | null | undefined>(undefined);
  const addToList = useAddRecipeToList(recipe.id);
  const navigate = useNavigate();
  const goToBook = () => {
    void navigate('/recipes');
  };
  const desktop = useIsDesktop();
  const editErrors = (prefix: 'rename' | 'add'): Record<RecipeEditError, string> => ({
    invalid: t(`recipes.${prefix}.invalid`),
    failed: t(`recipes.${prefix}.failed`),
  });

  // The side panel: on the right from `md` up, in the "⋯" sheet below it (PD-219).
  // `leave` closes the sheet before an action opens another page (PD-220).
  const panel = (leave: () => void) => (
    <>
      <AddToListPanel
        lists={userLists}
        // `?list=` chooses the list until the user picks another one (PD-138, PD-180).
        selected={pickedList === undefined ? chosenList : pickedList}
        pending={addToList.pending}
        result={addToList.result}
        failed={addToList.failed}
        onSelect={setPickedList}
        onAdd={addToList.add}
        onOpenList={leave}
      />
      {shareLink === null ? null : (
        <ShareLinkField
          link={shareLink.link}
          copied={shareLink.copied}
          onCopy={shareLink.onCopy}
          copy={{
            label: t('recipes.share.label'),
            hint: t('recipes.share.hint'),
            copy: t('recipes.share.copy'),
            copied: t('recipes.share.copied'),
          }}
        />
      )}
      {recipe.role === 'owner' ? (
        <RecipientsPanel
          recipients={recipe.recipients}
          pending={management.pending}
          onRemoveRecipient={management.removeRecipient}
          onRegenerateLink={management.regenerateLink}
          copy={{
            title: t('recipes.recipients.title'),
            none: t('recipes.recipients.none'),
            remove: (username) => t('recipes.recipients.remove', { username }),
            regenerate: t('recipes.recipients.regenerate'),
            confirmRegenerate: t('recipes.recipients.confirmRegenerate'),
            confirm: t('recipes.recipients.confirm'),
            cancel: t('recipes.recipients.cancel'),
          }}
        />
      ) : null}
      {recipe.role === 'owner' ? (
        <ListTogglesPanel
          lists={userLists}
          linkedListIds={links.shown(recipe.linkedLists.map((list) => list.id))}
          pending={links.pending}
          failed={links.failed}
          onToggle={(listId, linked) => {
            if (linked) {
              links.link(listId);
            } else {
              links.unlink(listId);
            }
          }}
          copy={{
            title: t('recipes.lists.title'),
            hint: t('recipes.lists.hint'),
            none: t('recipes.lists.none'),
            failed: t('recipes.lists.failed'),
          }}
        />
      ) : null}
      {management.failedAction === null ? null : (
        <Alert>{t(`recipes.actions.errors.${management.failedAction}`)}</Alert>
      )}
      <SharingActions
        canDelete={recipe.role === 'owner'}
        canLeave={recipe.role === 'recipient'}
        pending={management.pending}
        onDuplicate={() => {
          management.duplicate((copyId) => {
            leave();
            void navigate(`/recipes/${copyId}`);
          });
        }}
        onDelete={() => {
          management.deleteRecipe(goToBook);
        }}
        onLeave={() => {
          management.leaveRecipe(goToBook);
        }}
        copy={{
          duplicate: t('recipes.actions.duplicate'),
          leave: t('recipes.actions.leave'),
          delete: t('recipes.actions.delete'),
          confirmDelete: t('recipes.actions.confirmDelete', { name: recipe.name }),
          confirm: t('recipes.actions.confirm'),
          cancel: t('recipes.actions.cancel'),
        }}
      />
    </>
  );

  return (
    <section className="flex flex-col gap-6">
      <RecipeHeader
        name={recipe.name}
        ownerUsername={recipe.owner.username}
        bookHref={withChosenList('/recipes', chosenList)}
        renaming={editing.renaming}
        renameError={
          editing.renameError === null ? null : editErrors('rename')[editing.renameError]
        }
        onRename={editing.rename}
        options={
          <OptionsSheet label={t('optionsSheet.label')} closeLabel={t('optionsSheet.close')}>
            {panel}
          </OptionsSheet>
        }
      />
      <div className="flex flex-col gap-6 md:grid md:grid-cols-[minmax(0,1fr)_20rem] md:items-start">
        <div className="flex min-w-0 flex-col gap-6">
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
        </div>
        {desktop ? (
          <aside aria-label={t('recipes.page.panel')} className="sticky top-20 flex flex-col gap-6">
            {panel(() => undefined)}
          </aside>
        ) : null}
      </div>
    </section>
  );
}

/**
 * The owner's secret link and whether it was just copied (PD-136). The copied state belongs to
 * one token, so a regenerated link starts uncopied.
 */
function useShareLink(recipe: Recipe) {
  const [copiedToken, setCopiedToken] = useState<string | null>(null);
  const token = recipe.shareToken;
  if (token === null) {
    return null;
  }
  const link = new URL(recipeJoinPath(token), window.location.origin).toString();
  return {
    link,
    copied: copiedToken === token,
    onCopy: () => {
      void navigator.clipboard.writeText(link).then(() => {
        setCopiedToken(token);
      });
    },
  };
}
