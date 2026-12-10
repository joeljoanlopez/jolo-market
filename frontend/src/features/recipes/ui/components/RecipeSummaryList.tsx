import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { RecipeSummary } from '../../domain/recipe';

interface RecipeSummaryListProps {
  /** The accessible name of the list: the title of its group. */
  label: string;
  recipes: RecipeSummary[];
  /** Shared recipes say whose they are and through which lists they arrive (PD-139). */
  shared: boolean;
  /** Where each recipe opens. */
  hrefOf: (recipeId: string) => string;
}

/** One group of the recipe book: a card per recipe with its size, and the owner when shared. */
export function RecipeSummaryList({ label, recipes, shared, hrefOf }: RecipeSummaryListProps) {
  const { t } = useTranslation();

  return (
    <ul aria-label={label} className="grid grid-cols-1 gap-3 sm:grid-cols-2">
      {recipes.map((recipe) => (
        <Card
          key={recipe.id}
          as="li"
          variant="interactive"
          className="relative flex flex-col gap-1 p-4"
        >
          {/* A stretched link: the whole card is the target while the link name stays the recipe name. */}
          <Link
            to={hrefOf(recipe.id)}
            className="font-bold text-foreground outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-focus"
          >
            {recipe.name}
          </Link>
          {shared ? (
            <Text as="span" size="sm" tone="muted">
              {recipe.lists.length === 0
                ? t('recipes.book.sharedBy', { username: recipe.ownerUsername })
                : t('recipes.book.sharedByThrough', {
                    username: recipe.ownerUsername,
                    lists: recipe.lists.map((list) => list.name).join(', '),
                  })}
            </Text>
          ) : null}
          <Text as="span" size="sm" tone="muted">
            {t('recipes.book.ingredients', { count: recipe.ingredientCount })}
          </Text>
        </Card>
      ))}
    </ul>
  );
}
