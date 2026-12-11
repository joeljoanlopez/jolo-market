import { act, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { badGateway, FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { FakeVoiceRecorder } from '@/test/FakeVoiceRecorder';
import { renderHookWithSuggestions } from '@/test/renderHookWithSuggestions';

import { MAX_RECORDING_SECONDS, useVoiceNote } from './useVoiceNote';

function renderVoiceNote(
  recorder = new FakeVoiceRecorder(),
  suggestions = new FakeSuggestionsApi(),
) {
  const onTranscribed = vi.fn<(text: string) => void>();
  const rendered = renderHookWithSuggestions(
    () => useVoiceNote(recorder, onTranscribed),
    suggestions,
  );
  return { ...rendered, recorder, suggestions, onTranscribed };
}

describe('useVoiceNote', () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('starts idle', () => {
    const { result } = renderVoiceNote();

    expect(result.current.state).toEqual({ status: 'idle' });
  });

  it('records and counts the seconds', async () => {
    const { result, recorder } = renderVoiceNote();

    await act(() => result.current.start());
    expect(recorder.recording).toBe(true);
    expect(result.current.state).toEqual({ status: 'recording', seconds: 0 });

    await act(() => vi.advanceTimersByTimeAsync(2000));
    expect(result.current.state).toEqual({ status: 'recording', seconds: 2 });
  });

  it('uploads the audio on stop and hands over its text', async () => {
    const { result, recorder, suggestions, onTranscribed } = renderVoiceNote();
    suggestions.transcription = 'Quiero modo oscuro';

    await act(() => result.current.start());
    await act(() => result.current.stop());

    await waitFor(() => {
      expect(onTranscribed).toHaveBeenCalledWith('Quiero modo oscuro');
    });
    expect(suggestions.transcribed).toEqual([recorder.audio]);
    expect(recorder.recording).toBe(false);
    expect(result.current.state).toEqual({ status: 'idle' });
  });

  it('is transcribing while the upload runs', async () => {
    const suggestions = new FakeSuggestionsApi();
    let finish: (text: string) => void = () => undefined;
    suggestions.transcribe = () =>
      new Promise((resolve) => {
        finish = resolve;
      });
    const { result } = renderVoiceNote(new FakeVoiceRecorder(), suggestions);

    await act(() => result.current.start());
    act(() => {
      void result.current.stop();
    });
    await waitFor(() => {
      expect(result.current.state).toEqual({ status: 'transcribing' });
    });

    await act(() => {
      finish('hola');
      return Promise.resolve();
    });
    expect(result.current.state).toEqual({ status: 'idle' });
  });

  it('stops by itself at 3 minutes (PD-209)', async () => {
    const { result, recorder, suggestions } = renderVoiceNote();

    await act(() => result.current.start());
    await act(() => vi.advanceTimersByTimeAsync(MAX_RECORDING_SECONDS * 1000));

    expect(MAX_RECORDING_SECONDS).toBe(180);
    expect(recorder.recording).toBe(false);
    await waitFor(() => {
      expect(suggestions.transcribed).toHaveLength(1);
    });
  });

  it('says so when the microphone is denied (PD-207)', async () => {
    const recorder = new FakeVoiceRecorder();
    recorder.startError = new DOMException('Denied', 'NotAllowedError');
    const { result } = renderVoiceNote(recorder);

    await act(() => result.current.start());

    expect(result.current.state).toEqual({ status: 'error', error: 'microphone' });
  });

  it('says so when the transcription fails, without handing over any text (PD-207)', async () => {
    const suggestions = new FakeSuggestionsApi();
    suggestions.transcribeError = badGateway();
    const { result, onTranscribed } = renderVoiceNote(new FakeVoiceRecorder(), suggestions);

    await act(() => result.current.start());
    await act(() => result.current.stop());

    await waitFor(() => {
      expect(result.current.state).toEqual({ status: 'error', error: 'transcription' });
    });
    expect(onTranscribed).not.toHaveBeenCalled();
  });

  it('can record again after an error', async () => {
    const suggestions = new FakeSuggestionsApi();
    suggestions.transcribeError = badGateway();
    const { result } = renderVoiceNote(new FakeVoiceRecorder(), suggestions);
    await act(() => result.current.start());
    await act(() => result.current.stop());

    await act(() => result.current.start());

    expect(result.current.state).toEqual({ status: 'recording', seconds: 0 });
  });

  it('frees the microphone when the page closes while recording', async () => {
    const { result, recorder, unmount } = renderVoiceNote();
    await act(() => result.current.start());

    unmount();

    expect(recorder.cancelled).toBe(1);
  });
});
