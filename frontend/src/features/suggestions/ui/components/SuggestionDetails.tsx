import { cva } from 'class-variance-authority';
import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

import {
  formatSuggestionDate,
  type IssueStatus,
  type SuggestionType,
} from '../../domain/suggestion';

const statusVariants = cva('inline-flex rounded-full px-2 font-sans text-xs font-medium', {
  variants: {
    status: {
      open: 'bg-primary text-primary-foreground',
      closed: 'border border-border bg-surface text-muted',
    },
  },
});

/** "Activa" or "Cerrada"; nothing when GitHub did not say (PD-204, PD-211). */
export function IssueStatusBadge({ status }: { status: IssueStatus }) {
  const { t } = useTranslation();
  if (status === 'unknown') {
    return null;
  }
  return <span className={statusVariants({ status })}>{t(`suggestions.statuses.${status}`)}</span>;
}

/** The type and the date of a suggestion, on one muted line. */
export function SuggestionMeta({
  type,
  createdAt,
}: {
  type: SuggestionType | null;
  createdAt: Date;
}) {
  const { t } = useTranslation();
  return (
    <Text as="span" size="sm" tone="muted">
      {type === null ? t('suggestions.noType') : t(`suggestions.form.types.${type}`)}
      {' · '}
      {formatSuggestionDate(createdAt)}
    </Text>
  );
}
