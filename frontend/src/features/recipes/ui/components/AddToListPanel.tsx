import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Label } from '@/shared/ui/atoms/Label/Label';
import { Select } from '@/shared/ui/atoms/Select/Select';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { AddToListResult, RecipeListRef } from '../../domain/recipe';

interface AddToListPanelProps {
  /** The lists the user owns or has joined, or `null` while they load. */
  lists: RecipeListRef[] | null;
  /** The chosen list, or `null` until the user picks one (PD-180). */
  selected: string | null;
  pending: boolean;
  result: (AddToListResult & { listId: string }) | null;
  failed: boolean;
  onSelect: (listId: string | null) => void;
  onAdd: (listId: string) => void;
  /** Runs when "Ver la lista" opens the list, so the options sheet closes (PD-220). */
  onOpenList: () => void;
}

/** "Añadir a la lista": pick one of the user's lists and copy the ingredients to it (PD-135, PD-138). */
export function AddToListPanel({
  lists,
  selected,
  pending,
  result,
  failed,
  onSelect,
  onAdd,
  onOpenList,
}: AddToListPanelProps) {
  const { t } = useTranslation();
  const titleId = useId();
  const selectId = useId();
  const resultList = lists?.find((list) => list.id === result?.listId) ?? null;

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-3">
      <span id={titleId}>
        <Text as="h2" size="lg" weight="bold">
          {t('recipes.addToList.title')}
        </Text>
      </span>
      <form
        className="flex flex-col gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          if (selected !== null) {
            onAdd(selected);
          }
        }}
      >
        <div className="flex flex-col gap-1">
          <Label htmlFor={selectId}>{t('recipes.addToList.list')}</Label>
          <Select
            id={selectId}
            value={selected ?? ''}
            onChange={(event) => {
              onSelect(event.target.value === '' ? null : event.target.value);
            }}
          >
            <option value="">{t('recipes.addToList.choose')}</option>
            {(lists ?? []).map((list) => (
              <option key={list.id} value={list.id}>
                {list.name}
              </option>
            ))}
          </Select>
        </div>
        <div>
          <Button type="submit" className="h-11" disabled={selected === null || pending}>
            {t('recipes.addToList.submit')}
          </Button>
        </div>
      </form>
      <div role="status" aria-label={t('recipes.addToList.resultLabel')}>
        {result === null ? null : (
          <div className="flex flex-col gap-1">
            <Text size="sm" weight="medium">
              {t('recipes.addToList.added', {
                count: result.added,
                list: resultList?.name ?? '',
              })}
            </Text>
            {result.alreadyInList === 0 ? null : (
              <Text size="sm">
                {t('recipes.addToList.alreadyInList', { count: result.alreadyInList })}
              </Text>
            )}
            {result.unavailable === 0 ? null : (
              <Text size="sm">
                {t('recipes.addToList.unavailable', { count: result.unavailable })}
              </Text>
            )}
            <Link
              to={`/lists/${result.listId}`}
              onClick={onOpenList}
              className="text-sm text-primary underline underline-offset-2"
            >
              {t('recipes.addToList.viewList')}
            </Link>
          </div>
        )}
      </div>
      {failed ? <Alert>{t('recipes.addToList.failed')}</Alert> : null}
    </section>
  );
}
