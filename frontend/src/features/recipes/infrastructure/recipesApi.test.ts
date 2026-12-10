import { http, HttpResponse } from 'msw/http';
import { describe, expect, it } from 'vitest';

import {
  ConflictError,
  NotFoundError,
  UnexpectedResponseError,
  ValidationError,
} from '@/shared/http/errors';
import { createHttpClient } from '@/shared/http/httpClient';
import { server } from '@/test/server';

import { createRecipesApi } from './recipesApi';

const baseUrl = 'http://localhost';
const api = createRecipesApi(createHttpClient({ baseUrl }));
const recipeId = '0193-recipe';

function problem(status: number, title: string) {
  return HttpResponse.json(
    { type: 'about:blank', title, status },
    { status, headers: { 'Content-Type': 'application/problem+json' } },
  );
}

/** The `GET /api/recipes/{id}` example of docs/architecture.md. */
const recipeJson = {
  id: recipeId,
  name: 'Lentejas',
  role: 'owner',
  version: 4,
  owner: { id: 'user-maria', username: 'maria' },
  ingredients: [
    { id: 'i1', quantity: 2, type: 'text', text: 'sal', product: null },
    {
      id: 'i2',
      quantity: 1,
      type: 'product',
      text: null,
      product: {
        id: 'p1',
        name: 'Lentejas pardinas',
        brand: 'Hacendado',
        supermarketId: 'mercadona',
        supermarketName: 'Mercadona',
        priceCents: 189,
        imageUrl: null,
        available: true,
      },
    },
    {
      id: 'i3',
      quantity: 1,
      type: 'product',
      text: null,
      product: {
        id: 'p-gone',
        name: null,
        brand: null,
        supermarketId: null,
        supermarketName: null,
        priceCents: null,
        imageUrl: null,
        available: false,
      },
    },
  ],
  shareToken: 'kq3',
  recipients: [{ id: 'user-joan', username: 'joan' }],
  linkedLists: [{ id: 'list-1', name: 'Compra semanal' }],
};

/** Records what the API received, so each test can check method, path, body and CSRF header. */
function recordRequests() {
  const received: { method: string; path: string; body: unknown; csrf: string | null }[] = [];
  const record = async (request: Request) => {
    const text = await request.text();
    received.push({
      method: request.method,
      path: new URL(request.url).pathname,
      body: text === '' ? undefined : (JSON.parse(text) as unknown),
      csrf: request.headers.get('X-Requested-With'),
    });
  };
  return { received, record };
}

describe('recipesApi', () => {
  it('reads the recipe book, mine and shared with their lists', async () => {
    server.use(
      http.get(`${baseUrl}/api/recipes`, () =>
        HttpResponse.json({
          mine: [
            { id: 'r1', name: 'Arroz', ingredientCount: 3, ownerUsername: 'maria', lists: [] },
          ],
          shared: [
            {
              id: 'r2',
              name: 'Sopa',
              ingredientCount: 0,
              ownerUsername: 'joan',
              lists: [{ id: 'list-1', name: 'Compra semanal' }],
            },
          ],
        }),
      ),
    );

    await expect(api.listMyRecipes()).resolves.toEqual({
      mine: [{ id: 'r1', name: 'Arroz', ingredientCount: 3, ownerUsername: 'maria', lists: [] }],
      shared: [
        {
          id: 'r2',
          name: 'Sopa',
          ingredientCount: 0,
          ownerUsername: 'joan',
          lists: [{ id: 'list-1', name: 'Compra semanal' }],
        },
      ],
    });
  });

  it('rejects a recipe book without its groups', async () => {
    server.use(http.get(`${baseUrl}/api/recipes`, () => HttpResponse.json({ mine: [] })));

    await expect(api.listMyRecipes()).rejects.toBeInstanceOf(UnexpectedResponseError);
  });

  it('creates a recipe and resolves with its id', async () => {
    const { received, record } = recordRequests();
    server.use(
      http.post(`${baseUrl}/api/recipes`, async ({ request }) => {
        await record(request);
        return HttpResponse.json({ id: 'r1' }, { status: 201 });
      }),
    );

    await expect(api.createRecipe('Lentejas')).resolves.toBe('r1');
    expect(received).toEqual([
      { method: 'POST', path: '/api/recipes', body: { name: 'Lentejas' }, csrf: 'XMLHttpRequest' },
    ]);
  });

  it('rejects an invalid name with a ValidationError', async () => {
    server.use(http.post(`${baseUrl}/api/recipes`, () => problem(422, 'Unprocessable Content')));

    await expect(api.createRecipe('')).rejects.toBeInstanceOf(ValidationError);
  });

  it('follows a recipe through its link and resolves with its id', async () => {
    server.use(
      http.post(`${baseUrl}/api/recipes/join/kq3`, () => HttpResponse.json({ id: recipeId })),
    );

    await expect(api.joinRecipe('kq3')).resolves.toBe(recipeId);
  });

  it('rejects an unknown link with a NotFoundError', async () => {
    server.use(http.post(`${baseUrl}/api/recipes/join/nope`, () => problem(404, 'Not Found')));

    await expect(api.joinRecipe('nope')).rejects.toBeInstanceOf(NotFoundError);
  });

  it('reads a recipe with its ETag, its ingredients and the owner details', async () => {
    let ifNoneMatch: string | null = 'unset';
    server.use(
      http.get(`${baseUrl}/api/recipes/${recipeId}`, ({ request }) => {
        ifNoneMatch = request.headers.get('If-None-Match');
        return HttpResponse.json(recipeJson, { headers: { ETag: '"4"' } });
      }),
    );

    await expect(api.getRecipe(recipeId)).resolves.toEqual({
      status: 'changed',
      etag: '"4"',
      recipe: {
        id: recipeId,
        name: 'Lentejas',
        role: 'owner',
        version: 4,
        owner: { id: 'user-maria', username: 'maria' },
        ingredients: [
          { id: 'i1', quantity: 2, type: 'text', text: 'sal' },
          {
            id: 'i2',
            quantity: 1,
            type: 'product',
            product: {
              id: 'p1',
              name: 'Lentejas pardinas',
              brand: 'Hacendado',
              supermarketId: 'mercadona',
              supermarketName: 'Mercadona',
              priceCents: 189,
              imageUrl: null,
              available: true,
            },
          },
          {
            id: 'i3',
            quantity: 1,
            type: 'product',
            product: {
              id: 'p-gone',
              name: null,
              brand: null,
              supermarketId: null,
              supermarketName: null,
              priceCents: null,
              imageUrl: null,
              available: false,
            },
          },
        ],
        shareToken: 'kq3',
        recipients: [{ id: 'user-joan', username: 'joan' }],
        linkedLists: [{ id: 'list-1', name: 'Compra semanal' }],
      },
    });
    expect(ifNoneMatch).toBeNull();
  });

  it('sends the held ETag and reports a 304 as not modified', async () => {
    let ifNoneMatch: string | null = null;
    server.use(
      http.get(`${baseUrl}/api/recipes/${recipeId}`, ({ request }) => {
        ifNoneMatch = request.headers.get('If-None-Match');
        return new HttpResponse(null, { status: 304 });
      }),
    );

    await expect(api.getRecipe(recipeId, { etag: '"4"' })).resolves.toEqual({
      status: 'notModified',
    });
    expect(ifNoneMatch).toBe('"4"');
  });

  it('rejects a recipe with an unknown role', async () => {
    server.use(
      http.get(`${baseUrl}/api/recipes/${recipeId}`, () =>
        HttpResponse.json({ ...recipeJson, role: 'admin' }),
      ),
    );

    await expect(api.getRecipe(recipeId)).rejects.toBeInstanceOf(UnexpectedResponseError);
  });

  it('rejects a recipe the user cannot reach with a NotFoundError', async () => {
    server.use(http.get(`${baseUrl}/api/recipes/${recipeId}`, () => problem(404, 'Not Found')));

    await expect(api.getRecipe(recipeId)).rejects.toBeInstanceOf(NotFoundError);
  });

  it('sends every change to its endpoint', async () => {
    const { received, record } = recordRequests();
    const answer =
      (body: unknown, status = 200) =>
      async ({ request }: { request: Request }) => {
        await record(request);
        return body === undefined
          ? new HttpResponse(null, { status: 204 })
          : HttpResponse.json(body, { status });
      };
    const path = `${baseUrl}/api/recipes/${recipeId}`;
    server.use(
      http.patch(path, answer(undefined)),
      http.delete(path, answer(undefined)),
      http.post(`${path}/leave`, answer(undefined)),
      http.post(`${path}/share-token`, answer({ shareToken: 'new' })),
      http.delete(`${path}/recipients/user-joan`, answer(undefined)),
      http.post(`${path}/duplicate`, answer({ id: 'copy' }, 201)),
      http.put(`${path}/lists/list-1`, answer(undefined)),
      http.delete(`${path}/lists/list-1`, answer(undefined)),
      http.post(`${path}/ingredients`, answer({ id: 'i9' }, 201)),
      http.patch(`${path}/ingredients/i1`, answer(undefined)),
      http.delete(`${path}/ingredients/i1`, answer(undefined)),
      http.post(`${path}/add-to-list`, answer({ added: 2, alreadyInList: 1, unavailable: 0 })),
    );

    await api.renameRecipe(recipeId, 'Lentejas con chorizo');
    await api.deleteRecipe(recipeId);
    await api.leaveRecipe(recipeId);
    await expect(api.regenerateShareToken(recipeId)).resolves.toBe('new');
    await api.removeRecipient(recipeId, 'user-joan');
    await expect(api.duplicateRecipe(recipeId)).resolves.toBe('copy');
    await api.linkToList(recipeId, 'list-1');
    await api.unlinkFromList(recipeId, 'list-1');
    await expect(
      api.addIngredient(recipeId, { type: 'text', text: 'sal', quantity: 2 }),
    ).resolves.toBe('i9');
    await expect(api.addIngredient(recipeId, { type: 'product', productId: 'p1' })).resolves.toBe(
      'i9',
    );
    await api.updateIngredientQuantity(recipeId, 'i1', 3);
    await api.removeIngredient(recipeId, 'i1');
    await expect(api.addToList(recipeId, 'list-1')).resolves.toEqual({
      added: 2,
      alreadyInList: 1,
      unavailable: 0,
    });

    const base = `/api/recipes/${recipeId}`;
    expect(received.map(({ method, path: sent, body }) => [method, sent, body])).toEqual([
      ['PATCH', base, { name: 'Lentejas con chorizo' }],
      ['DELETE', base, undefined],
      ['POST', `${base}/leave`, undefined],
      ['POST', `${base}/share-token`, undefined],
      ['DELETE', `${base}/recipients/user-joan`, undefined],
      ['POST', `${base}/duplicate`, undefined],
      ['PUT', `${base}/lists/list-1`, undefined],
      ['DELETE', `${base}/lists/list-1`, undefined],
      ['POST', `${base}/ingredients`, { type: 'text', text: 'sal', quantity: 2 }],
      ['POST', `${base}/ingredients`, { type: 'product', productId: 'p1' }],
      ['PATCH', `${base}/ingredients/i1`, { quantity: 3 }],
      ['DELETE', `${base}/ingredients/i1`, undefined],
      ['POST', `${base}/add-to-list`, { listId: 'list-1' }],
    ]);
    expect(received.every((request) => request.csrf === 'XMLHttpRequest')).toBe(true);
  });

  it('rejects leaving a recipe reached only through a list with a ConflictError', async () => {
    server.use(
      http.post(`${baseUrl}/api/recipes/${recipeId}/leave`, () => problem(409, 'Conflict')),
    );

    await expect(api.leaveRecipe(recipeId)).rejects.toBeInstanceOf(ConflictError);
  });

  it('rejects an add-to-list answer without its counts', async () => {
    server.use(
      http.post(`${baseUrl}/api/recipes/${recipeId}/add-to-list`, () =>
        HttpResponse.json({ added: 1 }),
      ),
    );

    await expect(api.addToList(recipeId, 'list-1')).rejects.toBeInstanceOf(UnexpectedResponseError);
  });
});
