import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

interface ListProgressProps {
  listName: string;
  checked: number;
  total: number;
}

/** "x de y comprados" with a bar; "Lista vacía" without a bar when there are no items (PD-160). */
export function ListProgress({ listName, checked, total }: ListProgressProps) {
  const { t } = useTranslation();

  if (total === 0) {
    return (
      <Text as="span" size="sm" tone="muted">
        {t('lists.mine.noItems')}
      </Text>
    );
  }

  const percent = Math.round((checked / total) * 100);
  return (
    <div className="flex flex-col gap-1">
      <div className="flex items-center justify-between gap-2">
        <Text as="span" size="sm" tone="muted">
          {t('lists.mine.progress', { checked, total })}
        </Text>
        {checked === total && (
          <span className="rounded-full bg-primary px-2 text-sm font-medium text-primary-foreground">
            {t('lists.mine.complete')}
          </span>
        )}
      </div>
      <div
        role="progressbar"
        aria-label={t('lists.mine.progressLabel', { name: listName })}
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
