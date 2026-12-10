import { useId } from 'react';
import { useTranslation } from 'react-i18next';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Checkbox } from '@/shared/ui/atoms/Checkbox/Checkbox';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { RecipeListRef } from '../../domain/recipe';

interface RecipeListsPanelProps {
  /** The lists the owner owns or has joined, or `null` while they load. */
  lists: RecipeListRef[] | null;
  linkedListIds: ReadonlySet<string>;
  pending: boolean;
  failed: boolean;
  onToggle: (listId: string, linked: boolean) => void;
}

/** Owner only: shares the recipe with the users of their lists, one toggle per list (PD-139). */
export function RecipeListsPanel({
  lists,
  linkedListIds,
  pending,
  failed,
  onToggle,
}: RecipeListsPanelProps) {
  const { t } = useTranslation();
  const titleId = useId();

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-3">
      <span id={titleId}>
        <Text as="h2" size="lg" weight="bold">
          {t('recipes.lists.title')}
        </Text>
      </span>
      <Text size="sm" tone="muted">
        {t('recipes.lists.hint')}
      </Text>
      {lists !== null && lists.length === 0 ? (
        <Text size="sm">{t('recipes.lists.none')}</Text>
      ) : null}
      {lists !== null && lists.length > 0 ? (
        <ul className="flex flex-col">
          {lists.map((list) => (
            <li key={list.id}>
              <label className="flex min-h-11 cursor-pointer items-center gap-3">
                <Checkbox
                  checked={linkedListIds.has(list.id)}
                  disabled={pending}
                  onChange={(event) => {
                    onToggle(list.id, event.target.checked);
                  }}
                />
                <Text as="span">{list.name}</Text>
              </label>
            </li>
          ))}
        </ul>
      ) : null}
      {failed ? <Alert>{t('recipes.lists.failed')}</Alert> : null}
    </section>
  );
}
