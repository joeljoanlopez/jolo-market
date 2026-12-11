import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria, withSuggestions } from '@/test/FakeAuthGateway';
import { installFakeMicrophone, uninstallFakeMicrophone } from '@/test/FakeMediaRecorder';
import { badGateway, FakeSuggestionsApi } from '@/test/FakeSuggestionsApi';
import { renderApp } from '@/test/renderApp';

const form = es.suggestions.form;
const copy = es.suggestions.voiceNote;

function renderPage({ voiceNotes = true, suggestions = new FakeSuggestionsApi() } = {}) {
  renderApp('/suggestions', {
    auth: FakeAuthGateway.loggedInAs(withSuggestions(maria, { voiceNotes })),
    suggestions,
  });
  return suggestions;
}

async function record() {
  await userEvent.click(await screen.findByRole('button', { name: copy.record }));
  await userEvent.click(await screen.findByRole('button', { name: copy.stop }));
}

describe('SuggestionsPageContainer: voice notes (PD-206, PD-207, PD-209)', () => {
  afterEach(() => {
    uninstallFakeMicrophone();
  });

  it('has no microphone when voice notes are not configured', async () => {
    installFakeMicrophone();
    renderPage({ voiceNotes: false });

    await screen.findByRole('textbox', { name: form.text });
    expect(screen.queryByRole('button', { name: copy.record })).not.toBeInTheDocument();
  });

  it('has no microphone when the browser cannot record', async () => {
    renderPage();

    await screen.findByRole('textbox', { name: form.text });
    expect(screen.queryByRole('button', { name: copy.record })).not.toBeInTheDocument();
  });

  it('records, shows the timer, and fills the field with the transcription', async () => {
    const microphone = installFakeMicrophone();
    const suggestions = renderPage();
    suggestions.transcription = 'Quiero ver los precios de Lidl';

    await userEvent.click(await screen.findByRole('button', { name: copy.record }));
    expect(await screen.findByRole('timer')).toHaveTextContent('0:00 / 3:00');
    await userEvent.click(screen.getByRole('button', { name: copy.stop }));

    await waitFor(() => {
      expect(screen.getByRole('textbox', { name: form.text })).toHaveValue(
        'Quiero ver los precios de Lidl',
      );
    });
    expect(await suggestions.transcribed[0]?.text()).toBe('voice');
    expect(microphone.tracks[0]?.stop).toHaveBeenCalled();
  });

  it('appends the transcription to what the user already typed', async () => {
    installFakeMicrophone();
    const suggestions = renderPage();
    suggestions.transcription = 'en la lista de la compra';
    await userEvent.type(await screen.findByRole('textbox', { name: form.text }), 'Quiero fotos');

    await record();

    await waitFor(() => {
      expect(screen.getByRole('textbox', { name: form.text })).toHaveValue(
        'Quiero fotos en la lista de la compra',
      );
    });
  });

  it('does not send while recording', async () => {
    installFakeMicrophone();
    renderPage();
    await userEvent.type(await screen.findByRole('textbox', { name: form.text }), 'Quiero fotos');

    await userEvent.click(screen.getByRole('button', { name: copy.record }));

    expect(await screen.findByRole('button', { name: form.submit })).toBeDisabled();
  });

  it('keeps the text and says so when the microphone is denied', async () => {
    installFakeMicrophone({ deny: true });
    renderPage();
    await userEvent.type(await screen.findByRole('textbox', { name: form.text }), 'Quiero fotos');

    await userEvent.click(screen.getByRole('button', { name: copy.record }));

    expect(await screen.findByRole('alert')).toHaveTextContent(copy.errors.microphone);
    expect(screen.getByRole('textbox', { name: form.text })).toHaveValue('Quiero fotos');
  });

  it('keeps the text and says so when the transcription fails', async () => {
    installFakeMicrophone();
    const suggestions = new FakeSuggestionsApi();
    suggestions.transcribeError = badGateway();
    renderPage({ suggestions });
    await userEvent.type(await screen.findByRole('textbox', { name: form.text }), 'Quiero fotos');

    await record();

    expect(await screen.findByRole('alert')).toHaveTextContent(copy.errors.transcription);
    expect(screen.getByRole('textbox', { name: form.text })).toHaveValue('Quiero fotos');
  });
});
