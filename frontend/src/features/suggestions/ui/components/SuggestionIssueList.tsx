import { useTranslation } from 'react-i18next';

import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { SuggestionIssue } from '../../domain/suggestion';
import { IssueStatusBadge, RewriteAction, SuggestionMeta } from './SuggestionDetails';

interface SuggestionIssueListProps {
  /** Newest first. */
  issues: SuggestionIssue[];
  /** The issue AI is configured: the rewrite status and "Reintentar" show (PD-227). */
  issueRewrite: boolean;
  /** The suggestions whose retry is being sent. */
  retrying: readonly string[];
  onRetry: (suggestionId: string) => void;
}

/**
 * The repository's suggestion issues for admins (PD-212): title link, type, date, status and, for
 * an issue opened from the app, its author and its rewrite with "Reintentar" (PD-226).
 */
export function SuggestionIssueList({
  issues,
  issueRewrite,
  retrying,
  onRetry,
}: SuggestionIssueListProps) {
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
          <div className="flex flex-col items-end gap-2">
            <IssueStatusBadge status={issue.status} />
            {issueRewrite && issue.suggestionId !== null ? (
              <RewriteAction
                status={issue.status}
                rewriteStatus={issue.rewriteStatus}
                retrying={retrying.includes(issue.suggestionId)}
                onRetry={() => {
                  if (issue.suggestionId !== null) {
                    onRetry(issue.suggestionId);
                  }
                }}
              />
            ) : null}
          </div>
        </Card>
      ))}
    </ul>
  );
}
