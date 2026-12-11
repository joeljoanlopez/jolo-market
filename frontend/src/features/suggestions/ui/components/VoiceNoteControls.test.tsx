import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import { VoiceNoteControls } from './VoiceNoteControls';

const copy = es.suggestions.voiceNote;

function renderControls(state: Parameters<typeof VoiceNoteControls>[0]['state']) {
  const handlers = { onStart: vi.fn(), onStop: vi.fn() };
  renderWithProviders(<VoiceNoteControls state={state} {...handlers} />);
  return handlers;
}

describe('VoiceNoteControls', () => {
  it('offers to record', async () => {
    const { onStart } = renderControls({ status: 'idle' });

    await userEvent.click(screen.getByRole('button', { name: copy.record }));

    expect(onStart).toHaveBeenCalledOnce();
  });

  it('shows the time out of 3 minutes and a stop button while recording', async () => {
    const { onStop } = renderControls({ status: 'recording', seconds: 75 });

    expect(screen.getByRole('timer')).toHaveTextContent('Grabando 1:15 / 3:00');
    await userEvent.click(screen.getByRole('button', { name: copy.stop }));
    expect(onStop).toHaveBeenCalledOnce();
    expect(screen.queryByRole('button', { name: copy.record })).not.toBeInTheDocument();
  });

  it('says it is transcribing, with nothing to press', () => {
    renderControls({ status: 'transcribing' });

    expect(screen.getByRole('status')).toHaveTextContent(copy.transcribing);
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it.each([
    ['microphone', copy.errors.microphone],
    ['transcription', copy.errors.transcription],
  ] as const)('shows the %s error and lets the user record again', (error, message) => {
    renderControls({ status: 'error', error });

    expect(screen.getByRole('alert')).toHaveTextContent(message);
    expect(screen.getByRole('button', { name: copy.record })).toBeInTheDocument();
  });
});
