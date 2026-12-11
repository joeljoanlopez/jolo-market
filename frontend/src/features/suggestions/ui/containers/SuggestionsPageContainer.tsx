import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

import { useSubmitSuggestion } from '../../application/useSubmitSuggestion';
import { useSuggestionsAvailability } from '../../application/useSuggestionsAvailability';
import { useVoiceNote } from '../../application/useVoiceNote';
import { appendTranscription, type SuggestionType } from '../../domain/suggestion';
import { createMediaRecorderVoiceRecorder } from '../../infrastructure/mediaRecorderVoiceRecorder';
import { SuggestionForm } from '../components/SuggestionForm';
import { VoiceNoteControls } from '../components/VoiceNoteControls';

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

/**
 * Holds the text and the type; they stay when the send or a voice note fails (PD-207, PD-208).
 * A transcription is appended to the text (PD-209).
 */
function SuggestionFormContainer() {
  const { t } = useTranslation();
  const submission = useSubmitSuggestion();
  const availability = useSuggestionsAvailability();
  const [recorder] = useState(createMediaRecorderVoiceRecorder);
  const [text, setText] = useState('');
  const [type, setType] = useState<SuggestionType | null>(null);
  const [sentIssueUrl, setSentIssueUrl] = useState<string | null>(null);
  const voiceNote = useVoiceNote(recorder, (transcription) => {
    setText((current) => appendTranscription(current, transcription));
    setSentIssueUrl(null);
  });
  const recordingOrTranscribing =
    voiceNote.state.status === 'recording' || voiceNote.state.status === 'transcribing';

  return (
    <SuggestionForm
      text={text}
      type={type}
      error={submission.failed ? t('suggestions.form.failed') : null}
      sentIssueUrl={sentIssueUrl}
      pending={submission.pending || recordingOrTranscribing}
      voiceNote={
        availability.voiceNotes && recorder.isSupported() ? (
          <VoiceNoteControls
            state={voiceNote.state}
            onStart={() => void voiceNote.start()}
            onStop={() => void voiceNote.stop()}
          />
        ) : null
      }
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
