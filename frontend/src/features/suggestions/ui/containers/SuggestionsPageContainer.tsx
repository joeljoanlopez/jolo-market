import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

import { useSubmitSuggestion } from '../../application/useSubmitSuggestion';
import type { SuggestionType } from '../../domain/suggestion';
import { SuggestionForm } from '../components/SuggestionForm';

/** The /suggestions page: the form and "Mis sugerencias" (PD-211). */
export function SuggestionsPageContainer() {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-6">
      <div className="flex flex-col gap-2">
        <Text as="h1" size="2xl" weight="bold">
          {t('suggestions.title')}
        </Text>
        <Text tone="muted">{t('suggestions.intro')}</Text>
      </div>
      <SuggestionFormContainer />
    </section>
  );
}

/** Holds the text and the type; they stay when the send fails (PD-208). */
function SuggestionFormContainer() {
  const { t } = useTranslation();
  const submission = useSubmitSuggestion();
  const [text, setText] = useState('');
  const [type, setType] = useState<SuggestionType | null>(null);
  const [sentIssueUrl, setSentIssueUrl] = useState<string | null>(null);

  return (
    <SuggestionForm
      text={text}
      type={type}
      error={submission.failed ? t('suggestions.form.failed') : null}
      sentIssueUrl={sentIssueUrl}
      pending={submission.pending}
      onTextChange={(changed) => {
        setText(changed);
        setSentIssueUrl(null);
      }}
      onTypeChange={setType}
      onSubmit={() => {
        setSentIssueUrl(null);
        submission.submit(text.trim(), type, (issueUrl) => {
          setText('');
          setType(null);
          setSentIssueUrl(issueUrl);
        });
      }}
    />
  );
}
