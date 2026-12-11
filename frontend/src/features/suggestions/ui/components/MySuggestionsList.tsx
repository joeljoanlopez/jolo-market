import { useId } from 'react';
import { useTranslation } from 'react-i18next';

import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { MySuggestion } from '../../domain/suggestion';
import { IssueStatusBadge, SuggestionMeta } from './SuggestionDetails';

interface MySuggestionsListProps {
  /** Newest first. */
  suggestions: MySuggestion[];
}

/** "Mis sugerencias": each one with its title, type, date, status and issue link (PD-211). */
export function MySuggestionsList({ suggestions }: MySuggestionsListProps) {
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
              <IssueStatusBadge status={suggestion.status} />
            </Card>
          ))}
        </ul>
      )}
    </div>
  );
}
