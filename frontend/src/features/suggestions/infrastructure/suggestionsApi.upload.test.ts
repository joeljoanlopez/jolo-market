// @vitest-environment node
// Multipart bodies need Node's own FormData and File: jsdom's make Node's fetch miscount the length.
import { http, HttpResponse } from 'msw/http';
import { describe, expect, it } from 'vitest';

import { createHttpClient } from '@/shared/http/httpClient';
import { server } from '@/test/server';

import { createSuggestionsApi } from './suggestionsApi';

const baseUrl = 'http://localhost';
const api = createSuggestionsApi(createHttpClient({ baseUrl }));
const transcriptionsPath = `${baseUrl}/api/suggestions/transcriptions`;

describe('suggestionsApi voice notes', () => {
  it('uploads the recorded audio and resolves with its transcription', async () => {
    let received: { name: string; type: string; contents: string } | null = null;
    server.use(
      http.post(transcriptionsPath, async ({ request }) => {
        const audio = (await request.formData()).get('audio');
        if (audio !== null && typeof audio !== 'string') {
          received = { name: audio.name, type: audio.type, contents: await audio.text() };
        }
        return HttpResponse.json({ text: 'Quiero una lista nueva' });
      }),
    );

    await expect(
      api.transcribe(new Blob(['opus'], { type: 'audio/webm;codecs=opus' })),
    ).resolves.toBe('Quiero una lista nueva');
    expect(received).toEqual({ name: 'voice-note.webm', type: 'audio/webm', contents: 'opus' });
  });

  it('names a recording without a type as WebM audio', async () => {
    let type = '';
    server.use(
      http.post(transcriptionsPath, async ({ request }) => {
        const audio = (await request.formData()).get('audio');
        type = audio === null || typeof audio === 'string' ? '' : audio.type;
        return HttpResponse.json({ text: 'hola' });
      }),
    );

    await api.transcribe(new Blob(['opus']));

    expect(type).toBe('audio/webm');
  });
});
