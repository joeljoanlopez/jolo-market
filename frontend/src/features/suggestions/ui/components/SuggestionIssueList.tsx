import { useTranslation } from 'react-i18next';

import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { SuggestionIssue } from '../../domain/suggestion';
import { IssueStatusBadge, SuggestionMeta } from './SuggestionDetails';

interface SuggestionIssueListProps {
  /** Newest first. */
  issues: SuggestionIssue[];
}

/**
 * The repository's suggestion issues for admins (PD-212): title link, type, date, status and, for
 * an issue opened from the app, its author.
 */
export function SuggestionIssueList({ issues }: SuggestionIssueListProps) {
  const { t } = useTranslation();

  return (
    <ul aria-label={t('suggestions.admin.list')} className="flex flex-col gap-2">
      {issues.map((issue) => (
        <Card
          as="li"
          key={issue.number}
          variant="elevated"
          className="flex flex-wrap items-start justify-between gap-2 p-3"
        >
          <div className="flex min-w-0 flex-col items-start gap-1">
            <a
              href={issue.issueUrl}
              target="_blank"
              rel="noreferrer"
              aria-label={t('suggestions.mine.openIssue', { title: issue.title })}
              className="font-sans font-medium break-words text-primary underline"
            >
              {issue.title}
            </a>
            <SuggestionMeta type={issue.type} createdAt={issue.createdAt} />
            {issue.author === null ? null : (
              <Text as="span" size="sm" tone="muted">
                {t('suggestions.admin.author', { username: issue.author })}
              </Text>
            )}
          </div>
          <IssueStatusBadge status={issue.status} />
        </Card>
      ))}
    </ul>
  );
}
