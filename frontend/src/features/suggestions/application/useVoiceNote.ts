import { useCallback, useEffect, useRef, useState } from 'react';

import { useSuggestionsApi } from './suggestionsApiContext';
import type { VoiceRecorder, VoiceRecording } from './VoiceRecorder';

/** A voice note stops by itself after 3 minutes (PD-209). */
export const MAX_RECORDING_SECONDS = 180;

/** `microphone`: denied or unavailable; `transcription`: the upload or the AI failed (PD-207). */
export type VoiceNoteError = 'microphone' | 'transcription';

export type VoiceNoteState =
  | { status: 'idle' }
  | { status: 'recording'; seconds: number }
  | { status: 'transcribing' }
  | { status: 'error'; error: VoiceNoteError };

export interface VoiceNote {
  state: VoiceNoteState;
  start: () => Promise<void>;
  stop: () => Promise<void>;
}

/**
 * Records a voice note and hands its transcription to `onTranscribed` (PD-206, PD-209). The audio
 * lives only between the stop and the upload: it is never kept (PD-204).
 */
export function useVoiceNote(
  recorder: VoiceRecorder,
  onTranscribed: (text: string) => void,
): VoiceNote {
  const api = useSuggestionsApi();
  const [state, setState] = useState<VoiceNoteState>({ status: 'idle' });
  const recording = useRef<VoiceRecording | null>(null);
  const timers = useRef<number[]>([]);
  const handOver = useRef(onTranscribed);

  useEffect(() => {
    handOver.current = onTranscribed;
  }, [onTranscribed]);

  const clearTimers = useCallback(() => {
    timers.current.forEach((timer) => {
      window.clearTimeout(timer);
      window.clearInterval(timer);
    });
    timers.current = [];
  }, []);

  const stop = useCallback(async () => {
    const current = recording.current;
    if (current === null) {
      return;
    }
    recording.current = null;
    clearTimers();
    setState({ status: 'transcribing' });
    try {
      const text = await api.transcribe(await current.stop());
      handOver.current(text);
      setState({ status: 'idle' });
    } catch {
      setState({ status: 'error', error: 'transcription' });
    }
  }, [api, clearTimers]);

  const start = useCallback(async () => {
    if (recording.current !== null) {
      return;
    }
    try {
      recording.current = await recorder.start();
    } catch {
      setState({ status: 'error', error: 'microphone' });
      return;
    }
    setState({ status: 'recording', seconds: 0 });
    timers.current = [
      window.setInterval(() => {
        setState((previous) =>
          previous.status === 'recording'
            ? { status: 'recording', seconds: previous.seconds + 1 }
            : previous,
        );
      }, 1000),
      window.setTimeout(() => {
        void stop();
      }, MAX_RECORDING_SECONDS * 1000),
    ];
  }, [recorder, stop]);

  useEffect(
    () => () => {
      clearTimers();
      recording.current?.cancel();
      recording.current = null;
    },
    [clearTimers],
  );

  return { state, start, stop };
}
