import { ChefHat, Plus } from 'lucide-react';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { EmptyState } from '@/shared/ui/molecules/EmptyState/EmptyState';

import {
  useCreateRecipe,
  useRecipeBook,
  type CreateRecipeError,
} from '../../application/useRecipeBook';
import { orderForList, type RecipeBook } from '../../domain/recipe';
import { CreateRecipeForm } from '../components/CreateRecipeForm';
import { RecipeSummaryList } from '../components/RecipeSummaryList';
import { useChosenList, withChosenList } from './useChosenList';

/** `/recipes`: the recipe book, mine and shared with me, and the create form (PD-138, PD-181). */
export function RecipeBookContainer() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const book = useRecipeBook();
  const createRecipe = useCreateRecipe();
  const [name, setName] = useState('');
  const [creating, setCreating] = useState(false);
  const createErrors: Record<CreateRecipeError, string> = {
    invalid: t('recipes.create.invalid'),
    failed: t('recipes.create.failed'),
  };
  const startCreating = () => {
    setCreating(true);
  };

  return (
    <section className="flex flex-col gap-6">
      <div className="flex items-center justify-between gap-3">
        <Text as="h1" size="2xl" weight="bold">
          {t('recipes.book.title')}
        </Text>
        {!creating && (
          <Button className="h-11" onClick={startCreating}>
            <Icon icon={Plus} size="sm" />
            {t('recipes.create.open')}
          </Button>
        )}
      </div>
      {creating && (
        <CreateRecipeForm
          name={name}
          pending={createRecipe.pending}
          error={createRecipe.error === null ? null : createErrors[createRecipe.error]}
          onNameChange={setName}
          onSubmit={() => {
            createRecipe.create(name, (recipeId) => {
              void navigate(`/recipes/${recipeId}`);
            });
          }}
          onCancel={() => {
            setCreating(false);
            setName('');
          }}
        />
      )}
      {book.status === 'loading' ? (
        <div role="status">
          <Text tone="muted">{t('recipes.book.loading')}</Text>
        </div>
      ) : null}
      {book.status === 'error' ? (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('recipes.book.loadFailed')}</Text>
          <Button variant="secondary" onClick={book.retry}>
            {t('recipes.book.retry')}
          </Button>
        </div>
      ) : null}
      {book.status === 'success' ? <BookGroups book={book.book} onCreate={startCreating} /> : null}
    </section>
  );
}

function BookGroups({ book, onCreate }: { book: RecipeBook; onCreate: () => void }) {
  const { t } = useTranslation();
  const mineId = useId();
  const sharedId = useId();
  // With `?list=`, the recipes linked to it go first and each recipe opens with it chosen (PD-178).
  const chosenList = useChosenList();
  const hrefOf = (recipeId: string) => withChosenList(`/recipes/${recipeId}`, chosenList);
  const mine = orderForList(book.mine, chosenList);
  const shared = orderForList(book.shared, chosenList);

  if (book.mine.length === 0 && book.shared.length === 0) {
    return (
      <EmptyState
        icon={ChefHat}
        title={t('recipes.book.emptyTitle')}
        description={t('recipes.book.emptyHint')}
        action={{ label: t('recipes.book.emptyAction'), onClick: onCreate }}
      />
    );
  }

  return (
    <>
      <section aria-labelledby={mineId} className="flex flex-col gap-3">
        <span id={mineId}>
          <Text as="h2" size="xl" weight="bold">
            {t('recipes.book.mine')}
          </Text>
        </span>
        {book.mine.length === 0 ? (
          <Text tone="muted">{t('recipes.book.mineEmpty')}</Text>
        ) : (
          <RecipeSummaryList
            label={t('recipes.book.mine')}
            recipes={mine}
            shared={false}
            hrefOf={hrefOf}
          />
        )}
      </section>
      {book.shared.length === 0 ? null : (
        <section aria-labelledby={sharedId} className="flex flex-col gap-3">
          <span id={sharedId}>
            <Text as="h2" size="xl" weight="bold">
              {t('recipes.book.shared')}
            </Text>
          </span>
          <RecipeSummaryList
            label={t('recipes.book.shared')}
            recipes={shared}
            shared
            hrefOf={hrefOf}
          />
        </section>
      )}
    </>
  );
}
