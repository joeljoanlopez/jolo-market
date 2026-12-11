import { Mic, Square } from 'lucide-react';
import { useTranslation } from 'react-i18next';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { VoiceNoteState } from '../../application/useVoiceNote';
import { MAX_RECORDING_SECONDS } from '../../application/useVoiceNote';
import { formatRecordingTime } from '../../domain/suggestion';

interface VoiceNoteControlsProps {
  state: VoiceNoteState;
  onStart: () => void;
  onStop: () => void;
}

/** The microphone of the suggestion form: record, the timer and stop, then the transcription (PD-209). */
export function VoiceNoteControls({ state, onStart, onStop }: VoiceNoteControlsProps) {
  const { t } = useTranslation();

  if (state.status === 'transcribing') {
    return (
      <div role="status">
        <Text tone="muted">{t('suggestions.voiceNote.transcribing')}</Text>
      </div>
    );
  }

  if (state.status === 'recording') {
    return (
      <div className="flex flex-wrap items-center gap-3">
        <Button variant="secondary" className="h-11 gap-2" onClick={onStop}>
          <Icon icon={Square} size="sm" />
          {t('suggestions.voiceNote.stop')}
        </Button>
        <div role="timer">
          <Text as="span" size="sm">
            {t('suggestions.voiceNote.recording', {
              elapsed: formatRecordingTime(state.seconds),
              max: formatRecordingTime(MAX_RECORDING_SECONDS),
            })}
          </Text>
        </div>
      </div>
    );
  }

  return (
    <div className="flex flex-col items-start gap-2">
      {state.status === 'error' ? (
        <Alert>{t(`suggestions.voiceNote.errors.${state.error}`)}</Alert>
      ) : null}
      <Button variant="secondary" className="h-11 gap-2" onClick={onStart}>
        <Icon icon={Mic} size="sm" />
        {t('suggestions.voiceNote.record')}
      </Button>
    </div>
  );
}
