import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

import { useRetryRewrite } from '../../application/useRetryRewrite';
import { useSuggestionIssues } from '../../application/useSuggestionIssues';
import { useSuggestionsAvailability } from '../../application/useSuggestionsAvailability';
import type { IssueState } from '../../domain/suggestion';
import { SuggestionIssueList } from '../components/SuggestionIssueList';

const states: readonly IssueState[] = ['open', 'closed'];

/**
 * The /admin/suggestions page (ADMIN only): every suggestion issue of the repository (PD-212), with
 * "Reintentar" on the failed ones sent from the app (PD-226).
 */
export function AdminSuggestionsPageContainer() {
  const { t } = useTranslation();
  const [state, setState] = useState<IssueState>('open');

  return (
    <section className="flex flex-col gap-6">
      <Text as="h1" size="2xl" weight="bold">
        {t('suggestions.admin.title')}
      </Text>
      <div role="group" aria-label={t('suggestions.admin.filter')} className="flex gap-2">
        {states.map((option) => (
          <Button
            key={option}
            variant={option === state ? 'primary' : 'secondary'}
            aria-pressed={option === state}
            className="h-11"
            onClick={() => {
              setState(option);
            }}
          >
            {t(`suggestions.admin.states.${option}`)}
          </Button>
        ))}
      </div>
      <SuggestionIssuesContainer key={state} state={state} />
    </section>
  );
}

function SuggestionIssuesContainer({ state }: { state: IssueState }) {
  const { t } = useTranslation();
  const { issueRewrite } = useSuggestionsAvailability();
  const issues = useSuggestionIssues(state, issueRewrite);
  const retry = useRetryRewrite();

  if (issues.status === 'loading') {
    return (
      <div role="status">
        <Text tone="muted">{t('suggestions.admin.loading')}</Text>
      </div>
    );
  }
  if (issues.status === 'error') {
    return (
      <div className="flex flex-col items-start gap-3">
        <Text>{t('suggestions.admin.loadFailed')}</Text>
        <Button variant="secondary" onClick={issues.retry}>
          {t('suggestions.admin.retry')}
        </Button>
      </div>
    );
  }
  if (issues.issues.length === 0) {
    return <Text tone="muted">{t(`suggestions.admin.empty.${state}`)}</Text>;
  }
  return (
    <div className="flex flex-col items-start gap-3">
      {retry.failed ? <Alert>{t('suggestions.rewrite.failed')}</Alert> : null}
      <div className="w-full">
        <SuggestionIssueList
          issues={issues.issues}
          issueRewrite={issueRewrite}
          retrying={retry.retrying}
          onRetry={retry.retry}
        />
      </div>
      {issues.loadMoreFailed ? <Alert>{t('suggestions.admin.loadFailed')}</Alert> : null}
      {issues.hasMore ? (
        <Button variant="secondary" disabled={issues.loadingMore} onClick={issues.loadMore}>
          {t('suggestions.admin.more')}
        </Button>
      ) : null}
    </div>
  );
}
