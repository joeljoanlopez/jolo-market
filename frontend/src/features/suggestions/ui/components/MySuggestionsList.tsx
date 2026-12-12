import { useId } from 'react';
import { useTranslation } from 'react-i18next';

import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { MySuggestion } from '../../domain/suggestion';
import { IssueStatusBadge, RewriteAction, SuggestionMeta } from './SuggestionDetails';

interface MySuggestionsListProps {
  /** Newest first. */
  suggestions: MySuggestion[];
  /** The issue AI is configured: the rewrite status and "Reintentar" show (PD-227). */
  issueRewrite: boolean;
  /** The suggestions whose retry is being sent. */
  retrying: readonly string[];
  onRetry: (suggestionId: string) => void;
}

/**
 * "Mis sugerencias": each one with its title, type, date, status and issue link (PD-211), and its
 * rewrite with "Reintentar" (PD-226).
 */
export function MySuggestionsList({
  suggestions,
  issueRewrite,
  retrying,
  onRetry,
}: MySuggestionsListProps) {
  const { t } = useTranslation();
  const titleId = useId();

  return (
    <div className="flex flex-col gap-2">
      <span id={titleId}>
        <Text as="h2" size="lg" weight="bold">
          {t('suggestions.mine.title')}
        </Text>
      </span>
      {suggestions.length === 0 ? (
        <Text size="sm" tone="muted">
          {t('suggestions.mine.empty')}
        </Text>
      ) : (
        <ul aria-labelledby={titleId} className="flex flex-col gap-2">
          {suggestions.map((suggestion) => (
            <Card
              as="li"
              key={suggestion.id}
              variant="elevated"
              className="flex flex-wrap items-start justify-between gap-2 p-3"
            >
              <div className="flex min-w-0 flex-col items-start gap-1">
                <a
                  href={suggestion.issueUrl}
                  target="_blank"
                  rel="noreferrer"
                  aria-label={t('suggestions.mine.openIssue', { title: suggestion.title })}
                  className="font-sans font-medium break-words text-primary underline"
                >
                  {suggestion.title}
                </a>
                <SuggestionMeta type={suggestion.type} createdAt={suggestion.createdAt} />
              </div>
              <div className="flex flex-col items-end gap-2">
                <IssueStatusBadge status={suggestion.status} />
                {issueRewrite ? (
                  <RewriteAction
                    status={suggestion.status}
                    rewriteStatus={suggestion.rewriteStatus}
                    retrying={retrying.includes(suggestion.id)}
                    onRetry={() => {
                      onRetry(suggestion.id);
                    }}
                  />
                ) : null}
              </div>
            </Card>
          ))}
        </ul>
      )}
    </div>
  );
}
