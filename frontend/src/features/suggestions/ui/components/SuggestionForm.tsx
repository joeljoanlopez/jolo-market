import { useId, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Label } from '@/shared/ui/atoms/Label/Label';
import { Select } from '@/shared/ui/atoms/Select/Select';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { Textarea } from '@/shared/ui/atoms/Textarea/Textarea';

import {
  canSendSuggestion,
  MAX_SUGGESTION_LENGTH,
  MIN_SUGGESTION_LENGTH,
  suggestionLength,
  suggestionTypes,
  type SuggestionType,
} from '../../domain/suggestion';

interface SuggestionFormProps {
  text: string;
  /** `null`: the issue AI decides (PD-204). */
  type: SuggestionType | null;
  /** Spanish copy of the last error, if any. */
  error: string | null;
  /** The issue of the suggestion just sent, until the user types again (PD-216). */
  sentIssueUrl: string | null;
  pending: boolean;
  /** The microphone, when voice notes are available (PD-207). */
  voiceNote?: ReactNode;
  onTextChange: (text: string) => void;
  onTypeChange: (type: SuggestionType | null) => void;
  onSubmit: () => void;
}

const AI_CHOICE = 'ai';

/** The suggestion form: the text with its counter, the type and "Enviar" (PD-211, PD-217). */
export function SuggestionForm({
  text,
  type,
  error,
  sentIssueUrl,
  pending,
  voiceNote,
  onTextChange,
  onTypeChange,
  onSubmit,
}: SuggestionFormProps) {
  const { t } = useTranslation();
  const id = useId();
  const textId = `${id}-text`;
  const typeId = `${id}-type`;
  const countId = `${id}-count`;
  const hintId = `${id}-hint`;
  const tooShort = suggestionLength(text.trim()) < MIN_SUGGESTION_LENGTH;

  return (
    <form
      className="flex flex-col gap-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (canSendSuggestion(text) && !pending) {
          onSubmit();
        }
      }}
    >
      <div className="flex flex-col gap-1">
        <Label htmlFor={textId}>{t('suggestions.form.text')}</Label>
        <Textarea
          id={textId}
          name="text"
          value={text}
          maxLength={MAX_SUGGESTION_LENGTH}
          aria-describedby={tooShort ? `${countId} ${hintId}` : countId}
          onChange={(event) => {
            onTextChange(event.target.value);
          }}
        />
        <div className="flex items-start justify-between gap-2">
          <span id={hintId}>
            {tooShort ? (
              <Text as="span" size="sm" tone="muted">
                {t('suggestions.form.tooShort')}
              </Text>
            ) : null}
          </span>
          <span id={countId}>
            <Text as="span" size="sm" tone="muted">
              {t('suggestions.form.count', {
                count: suggestionLength(text),
                max: MAX_SUGGESTION_LENGTH,
              })}
            </Text>
          </span>
        </div>
        {voiceNote}
      </div>
      <div className="flex flex-col gap-1">
        <Label htmlFor={typeId}>{t('suggestions.form.type')}</Label>
        <Select
          id={typeId}
          name="type"
          value={type ?? AI_CHOICE}
          onChange={(event) => {
            const chosen = suggestionTypes.find((option) => option === event.target.value);
            onTypeChange(chosen ?? null);
          }}
        >
          <option value={AI_CHOICE}>{t('suggestions.form.types.ai')}</option>
          {suggestionTypes.map((option) => (
            <option key={option} value={option}>
              {t(`suggestions.form.types.${option}`)}
            </option>
          ))}
        </Select>
      </div>
      {error === null ? null : <Alert>{error}</Alert>}
      {sentIssueUrl === null ? null : (
        <div role="status" className="flex flex-wrap items-center gap-2">
          <Text as="span">{t('suggestions.form.sent')}</Text>
          <a
            href={sentIssueUrl}
            target="_blank"
            rel="noreferrer"
            className="font-sans text-primary underline"
          >
            {t('suggestions.form.seeIssue')}
          </a>
        </div>
      )}
      <div>
        <Button type="submit" disabled={tooShort || pending} className="h-11">
          {t('suggestions.form.submit')}
        </Button>
      </div>
    </form>
  );
}
