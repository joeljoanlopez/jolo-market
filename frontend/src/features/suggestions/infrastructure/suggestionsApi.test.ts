import { http, HttpResponse } from 'msw/http';
import { describe, expect, it } from 'vitest';

import { ServerError, UnexpectedResponseError } from '@/shared/http/errors';
import { createHttpClient } from '@/shared/http/httpClient';
import { server } from '@/test/server';

import { createSuggestionsApi } from './suggestionsApi';

const baseUrl = 'http://localhost';
const api = createSuggestionsApi(createHttpClient({ baseUrl }));
const suggestionsPath = `${baseUrl}/api/suggestions`;
const adminPath = `${baseUrl}/api/admin/suggestions`;

const mineJson = {
  id: 's1',
  title: '[Feature]: Compartir listas por WhatsApp',
  type: 'feature',
  createdAt: '2026-12-11T10:00:00+00:00',
  issueNumber: 42,
  issueUrl: 'https://github.com/acme/market/issues/42',
  status: 'open',
  rewriteStatus: 'failed',
};

const issueJson = {
  number: 7,
  title: 'Modo oscuro en el ticket',
  type: null,
  status: 'closed',
  createdAt: '2026-12-01T09:30:00+00:00',
  issueUrl: 'https://github.com/acme/market/issues/7',
  author: null,
  suggestionId: null,
  rewriteStatus: null,
};

function problem(status: number) {
  return HttpResponse.json(
    { type: 'about:blank', title: 'Error', status },
    { status, headers: { 'Content-Type': 'application/problem+json' } },
  );
}

describe('suggestionsApi', () => {
  it('sends the text and the chosen type and resolves with the new issue', async () => {
    let body: unknown;
    server.use(
      http.post(suggestionsPath, async ({ request }) => {
        body = await request.json();
        return HttpResponse.json(
          { id: 's9', issueUrl: 'https://github.com/acme/market/issues/9' },
          { status: 201 },
        );
      }),
    );

    await expect(api.submit('Quiero listas compartidas', 'feature')).resolves.toEqual({
      id: 's9',
      issueUrl: 'https://github.com/acme/market/issues/9',
    });
    expect(body).toEqual({ text: 'Quiero listas compartidas', type: 'feature' });
  });

  it('sends a null type when the AI should decide', async () => {
    let body: unknown;
    server.use(
      http.post(suggestionsPath, async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({ id: 's9', issueUrl: 'https://x/9' }, { status: 201 });
      }),
    );

    await api.submit('Quiero listas compartidas', null);

    expect(body).toEqual({ text: 'Quiero listas compartidas', type: null });
  });

  it('rejects with the API error when GitHub fails', async () => {
    server.use(http.post(suggestionsPath, () => problem(502)));

    await expect(api.submit('Quiero listas compartidas', null)).rejects.toBeInstanceOf(ServerError);
  });

  it('reads the user suggestions with their type, date and status', async () => {
    server.use(
      http.get(suggestionsPath, () =>
        HttpResponse.json({
          items: [mineJson, { ...mineJson, id: 's2', type: null, status: 'unknown' }],
        }),
      ),
    );

    await expect(api.mine()).resolves.toEqual([
      { ...mineJson, createdAt: new Date('2026-12-11T10:00:00Z') },
      {
        ...mineJson,
        id: 's2',
        type: null,
        status: 'unknown',
        createdAt: new Date(mineJson.createdAt),
      },
    ]);
  });

  it('rejects a suggestion with an unknown status', async () => {
    server.use(
      http.get(suggestionsPath, () => HttpResponse.json({ items: [{ ...mineJson, status: 'x' }] })),
    );

    await expect(api.mine()).rejects.toBeInstanceOf(UnexpectedResponseError);
  });

  it('rejects a suggestion with an unknown rewrite status', async () => {
    server.use(
      http.get(suggestionsPath, () =>
        HttpResponse.json({ items: [{ ...mineJson, rewriteStatus: 'done' }] }),
      ),
    );

    await expect(api.mine()).rejects.toBeInstanceOf(UnexpectedResponseError);
  });

  it('asks to retry the rewrite of a suggestion (PD-226)', async () => {
    let path = '';
    server.use(
      http.post(`${suggestionsPath}/:id/retry`, ({ request }) => {
        path = new URL(request.url).pathname;
        return new HttpResponse(null, { status: 202 });
      }),
    );

    await expect(api.retry('s1')).resolves.toBeUndefined();
    expect(path).toBe('/api/suggestions/s1/retry');
  });

  it('rejects the retry with the API error when it cannot be queued (PD-230)', async () => {
    server.use(http.post(`${suggestionsPath}/:id/retry`, () => problem(502)));

    await expect(api.retry('s1')).rejects.toBeInstanceOf(ServerError);
  });

  it('reads a page of the repository suggestion issues for admins', async () => {
    let search = '';
    server.use(
      http.get(adminPath, ({ request }) => {
        search = new URL(request.url).search;
        return HttpResponse.json({
          items: [
            issueJson,
            {
              ...issueJson,
              number: 8,
              type: 'bug',
              author: 'maria',
              suggestionId: 's8',
              rewriteStatus: 'rewriting',
            },
          ],
          hasMore: true,
        });
      }),
    );

    await expect(api.all('closed', 2)).resolves.toEqual({
      items: [
        { ...issueJson, createdAt: new Date('2026-12-01T09:30:00Z') },
        {
          ...issueJson,
          number: 8,
          type: 'bug',
          author: 'maria',
          suggestionId: 's8',
          rewriteStatus: 'rewriting',
          createdAt: new Date(issueJson.createdAt),
        },
      ],
      hasMore: true,
    });
    expect(search).toBe('?state=closed&page=2');
  });

  it('rejects an issue with an unknown type', async () => {
    server.use(
      http.get(adminPath, () =>
        HttpResponse.json({ items: [{ ...issueJson, type: 'idea' }], hasMore: false }),
      ),
    );

    await expect(api.all('open', 1)).rejects.toBeInstanceOf(UnexpectedResponseError);
  });
});
