import { cva } from 'class-variance-authority';
import { useTranslation } from 'react-i18next';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

import {
  canRetryRewrite,
  formatSuggestionDate,
  type IssueStatus,
  type RewriteStatus,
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

interface RewriteActionProps {
  status: IssueStatus;
  rewriteStatus: RewriteStatus | null;
  /** The retry is being sent: it already shows as rewriting. */
  retrying: boolean;
  onRetry: () => void;
}

/**
 * "Reescribiendo…" while the issue AI works on it, or "Reintentar" on an active suggestion whose
 * rewrite failed (PD-225, PD-226). Shown only when the issue AI is configured (PD-227).
 */
export function RewriteAction({ status, rewriteStatus, retrying, onRetry }: RewriteActionProps) {
  const { t } = useTranslation();
  if (retrying || rewriteStatus === 'rewriting') {
    return (
      <Text as="span" size="sm" tone="muted">
        {t('suggestions.rewrite.rewriting')}
      </Text>
    );
  }
  if (!canRetryRewrite(status, rewriteStatus)) {
    return null;
  }
  return (
    <Button variant="secondary" size="sm" onClick={onRetry}>
      {t('suggestions.rewrite.retry')}
    </Button>
  );
}
