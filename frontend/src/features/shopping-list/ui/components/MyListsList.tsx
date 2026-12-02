import { ListPlus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { EmptyState } from '@/shared/ui/molecules/EmptyState/EmptyState';

import type { ListSummary } from '../../domain/shoppingList';

interface MyListsListProps {
  lists: ListSummary[];
  /** Starts the creation of a list from the empty state (PD-164). */
  onCreate: () => void;
}

/** "My lists": a card per list, owned or shared, with its progress (PD-160). */
export function MyListsList({ lists, onCreate }: MyListsListProps) {
  const { t } = useTranslation();

  if (lists.length === 0) {
    return (
      <EmptyState
        icon={ListPlus}
        title={t('lists.mine.empty')}
        description={t('lists.mine.emptyHint')}
        action={{ label: t('lists.mine.createFirst'), onClick: onCreate }}
      />
    );
  }

  return (
    <ul aria-label={t('lists.mine.title')} className="grid grid-cols-1 gap-3 md:grid-cols-3">
      {lists.map((list) => (
        <Card
          key={list.id}
          as="li"
          variant="interactive"
          className="relative flex flex-col gap-2 p-4"
        >
          {/* A stretched link: the whole card is the target while the link name stays the list name. */}
          <Link
            to={`/lists/${list.id}`}
            className="font-bold text-foreground outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-focus"
          >
            {list.name}
          </Link>
          <Text as="span" size="sm" tone="muted">
            {list.role === 'owner'
              ? t('lists.mine.owned')
              : t('lists.mine.sharedBy', { username: list.ownerUsername })}
          </Text>
          <Progress list={list} />
        </Card>
      ))}
    </ul>
  );
}

function Progress({ list }: { list: ListSummary }) {
  const { t } = useTranslation();

  if (list.itemCount === 0) {
    return (
      <Text as="span" size="sm" tone="muted">
        {t('lists.mine.noItems')}
      </Text>
    );
  }

  const percent = Math.round((list.checkedCount / list.itemCount) * 100);
  return (
    <div className="flex flex-col gap-1">
      <div className="flex items-center justify-between gap-2">
        <Text as="span" size="sm" tone="muted">
          {t('lists.mine.progress', { checked: list.checkedCount, total: list.itemCount })}
        </Text>
        {list.checkedCount === list.itemCount && (
          <span className="rounded-full bg-primary px-2 text-sm font-medium text-primary-foreground">
            {t('lists.mine.complete')}
          </span>
        )}
      </div>
      <div
        role="progressbar"
        aria-label={t('lists.mine.progressLabel', { name: list.name })}
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={percent}
        className="h-2 overflow-hidden rounded-full bg-surface"
      >
        <div className="h-full bg-primary" style={{ width: `${String(percent)}%` }} />
      </div>
    </div>
  );
}
