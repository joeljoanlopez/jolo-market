import { http, HttpResponse } from 'msw/http';
import { describe, expect, it } from 'vitest';

import { NotFoundError, UnexpectedResponseError } from '@/shared/http/errors';
import { createHttpClient } from '@/shared/http/httpClient';
import { server } from '@/test/server';

import { createReceiptsApi } from './receiptsApi';

const baseUrl = 'http://localhost';
const api = createReceiptsApi(createHttpClient({ baseUrl }));
const receiptsPath = `${baseUrl}/api/receipts`;
const receiptPath = `${receiptsPath}/r1`;

const baseJson = {
  id: 'r1',
  status: 'confirmed',
  supermarketId: 'mercadona',
  supermarketName: 'Mercadona',
  date: '2026-11-14',
  totalCents: 2599,
  owner: { id: 'u1', username: 'maria' },
  uploadedAt: '2026-11-14T18:00:00+00:00',
};

const summaryJson = { ...baseJson, lists: [{ id: 'l1', name: 'Compra semanal' }] };

const receiptJson = {
  ...baseJson,
  status: 'draft',
  role: 'owner',
  differenceCents: -50,
  lines: [
    {
      id: 'line-1',
      kind: 'product',
      text: 'LECHE ENT.',
      unit: 'kg',
      quantity: 1500,
      amountCents: 750,
      linkedProduct: null,
      suggestedProduct: { id: 'p1', name: 'Leche entera', brand: 'Hacendado', available: true },
    },
    {
      id: 'line-2',
      kind: 'discount',
      text: 'DTO',
      unit: null,
      quantity: null,
      amountCents: 50,
      linkedProduct: null,
      suggestedProduct: null,
    },
  ],
  shareToken: 'kq3-Zx9_vQm3kT8wLr2Nf6Yb1Hc4Pj7Sd0Ga5Ue8Wq2',
  recipients: [{ id: 'u3', username: 'pedro' }],
  linkedLists: [{ id: 'l1', name: 'Compra semanal' }],
  lastRereadFailed: false,
};

function problem(status: number) {
  return HttpResponse.json(
    { type: 'about:blank', title: 'Error', status },
    { status, headers: { 'Content-Type': 'application/problem+json' } },
  );
}

describe('receiptsApi', () => {
  it('reads the pending and confirmed receipts of the user, with their owner and lists', async () => {
    server.use(
      http.get(receiptsPath, ({ request }) => {
        expect(new URL(request.url).search).toBe('');
        return HttpResponse.json({
          pending: [{ ...summaryJson, status: 'reading', date: null, totalCents: null }],
          confirmed: [summaryJson],
        });
      }),
    );

    const receipts = await api.myReceipts(null);

    expect(receipts.pending[0]).toMatchObject({ status: 'reading', date: null, totalCents: null });
    expect(receipts.confirmed).toEqual([
      { ...summaryJson, uploadedAt: new Date('2026-11-14T18:00:00Z') },
    ]);
  });

  it('reads the receipts of one list', async () => {
    server.use(
      http.get(receiptsPath, ({ request }) => {
        expect(new URL(request.url).searchParams.get('list')).toBe('l 1');
        return HttpResponse.json({ pending: [], confirmed: [summaryJson] });
      }),
    );

    await expect(api.myReceipts('l 1')).resolves.toMatchObject({ pending: [], confirmed: [{}] });
  });

  it('reads the personal spending and the spending of a list', async () => {
    const months = [
      {
        month: '2026-11',
        totalCents: 1500,
        supermarkets: [{ supermarketId: 'aldi', supermarketName: 'Aldi', totalCents: 1500 }],
      },
    ];
    const lists: (string | null)[] = [];
    server.use(
      http.get(`${receiptsPath}/spending`, ({ request }) => {
        lists.push(new URL(request.url).searchParams.get('list'));
        return HttpResponse.json({ months });
      }),
    );

    await expect(api.spending(null)).resolves.toEqual(months);
    await expect(api.spending('l1')).resolves.toEqual(months);
    expect(lists).toEqual([null, 'l1']);
  });

  it('reads a receipt with its role, lines and sharing', async () => {
    server.use(http.get(receiptPath, () => HttpResponse.json(receiptJson)));

    const receipt = await api.getReceipt('r1');

    expect(receipt).toMatchObject({
      role: 'owner',
      owner: { id: 'u1', username: 'maria' },
      differenceCents: -50,
      shareToken: 'kq3-Zx9_vQm3kT8wLr2Nf6Yb1Hc4Pj7Sd0Ga5Ue8Wq2',
      recipients: [{ id: 'u3', username: 'pedro' }],
      linkedLists: [{ id: 'l1', name: 'Compra semanal' }],
    });
    expect(receipt.lines).toEqual([
      {
        id: 'line-1',
        kind: 'product',
        text: 'LECHE ENT.',
        quantity: { unit: 'kg', value: 1500 },
        amountCents: 750,
        linkedProduct: null,
        suggestedProduct: { id: 'p1', name: 'Leche entera', brand: 'Hacendado', available: true },
      },
      {
        id: 'line-2',
        kind: 'discount',
        text: 'DTO',
        quantity: null,
        amountCents: 50,
        linkedProduct: null,
        suggestedProduct: null,
      },
    ]);
  });

  it('reads whether the last re-read read nothing (PD-238)', async () => {
    server.use(
      http.get(receiptPath, () => HttpResponse.json({ ...receiptJson, lastRereadFailed: true })),
    );

    await expect(api.getReceipt('r1')).resolves.toMatchObject({ lastRereadFailed: true });
  });

  it('reads a receipt shared with the user, without its sharing', async () => {
    server.use(
      http.get(receiptPath, () =>
        HttpResponse.json({
          ...receiptJson,
          role: 'listMember',
          shareToken: null,
          recipients: [],
          linkedLists: [],
        }),
      ),
    );

    await expect(api.getReceipt('r1')).resolves.toMatchObject({
      role: 'listMember',
      shareToken: null,
      recipients: [],
      linkedLists: [],
    });
  });

  it('rejects a body of the wrong shape', async () => {
    server.use(
      http.get(receiptPath, () => HttpResponse.json({ ...receiptJson, role: 'list' })),
      http.get(receiptsPath, () => HttpResponse.json({ pending: [] })),
      http.get(`${receiptsPath}/spending`, () => HttpResponse.json({ months: [{ month: 11 }] })),
    );

    await expect(api.getReceipt('r1')).rejects.toBeInstanceOf(UnexpectedResponseError);
    await expect(api.myReceipts(null)).rejects.toBeInstanceOf(UnexpectedResponseError);
    await expect(api.spending(null)).rejects.toBeInstanceOf(UnexpectedResponseError);
  });

  it('sends every edit to its endpoint', async () => {
    const calls: string[] = [];
    const record = async ({ request }: { request: Request }) => {
      const body = await request.text();
      calls.push(`${request.method} ${new URL(request.url).pathname} ${body}`);
      return request.method === 'POST' && request.url.endsWith('/lines')
        ? HttpResponse.json({ id: 'line-9' }, { status: 201 })
        : new HttpResponse(null, { status: 204 });
    };
    server.use(
      http.patch(receiptPath, record),
      http.post(`${receiptPath}/lines`, record),
      http.patch(`${receiptPath}/lines/line-1`, record),
      http.delete(`${receiptPath}/lines/line-1`, record),
      http.put(`${receiptPath}/lines/line-1/product`, record),
      http.delete(`${receiptPath}/lines/line-1/product`, record),
      http.post(`${receiptPath}/confirm`, record),
      http.delete(receiptPath, record),
    );

    await api.updateReceipt('r1', { date: '2026-11-14', totalCents: 100 });
    await expect(
      api.addLine('r1', { kind: 'discount', text: 'DTO', amountCents: 10 }),
    ).resolves.toBe('line-9');
    await api.updateLine('r1', 'line-1', { unit: 'units', quantity: 2 });
    await api.linkLine('r1', 'line-1', 'p1');
    await api.unlinkLine('r1', 'line-1');
    await api.removeLine('r1', 'line-1');
    await api.confirmReceipt('r1');
    await api.deleteReceipt('r1');

    expect(calls).toEqual([
      'PATCH /api/receipts/r1 {"date":"2026-11-14","totalCents":100}',
      'POST /api/receipts/r1/lines {"kind":"discount","text":"DTO","amountCents":10}',
      'PATCH /api/receipts/r1/lines/line-1 {"unit":"units","quantity":2}',
      'PUT /api/receipts/r1/lines/line-1/product {"productId":"p1"}',
      'DELETE /api/receipts/r1/lines/line-1/product ',
      'DELETE /api/receipts/r1/lines/line-1 ',
      'POST /api/receipts/r1/confirm ',
      'DELETE /api/receipts/r1 ',
    ]);
  });

  it('sends the sharing, linking and duplicating actions to their endpoints', async () => {
    const calls: string[] = [];
    const record =
      (answer: () => Response) =>
      ({ request }: { request: Request }) => {
        calls.push(`${request.method} ${new URL(request.url).pathname}`);
        return answer();
      };
    const noContent = () => new HttpResponse(null, { status: 204 });
    server.use(
      http.post(
        `${receiptsPath}/join/:token`,
        record(() => HttpResponse.json({ id: 'r1' })),
      ),
      http.post(
        `${receiptPath}/share-token`,
        record(() => HttpResponse.json({ shareToken: 'new-token-0000000000000000' })),
      ),
      http.delete(`${receiptPath}/recipients/u3`, record(noContent)),
      http.post(`${receiptPath}/leave`, record(noContent)),
      http.put(`${receiptPath}/lists/l1`, record(noContent)),
      http.delete(`${receiptPath}/lists/l1`, record(noContent)),
      http.post(
        `${receiptPath}/duplicate`,
        record(() => HttpResponse.json({ id: 'r2' }, { status: 201 })),
      ),
      http.post(
        `${receiptPath}/reread`,
        record(() => new HttpResponse(null, { status: 202 })),
      ),
    );

    await expect(api.joinReceipt('tok/en')).resolves.toBe('r1');
    await expect(api.regenerateShareToken('r1')).resolves.toBe('new-token-0000000000000000');
    await api.removeRecipient('r1', 'u3');
    await api.leaveReceipt('r1');
    await api.linkToList('r1', 'l1');
    await api.unlinkFromList('r1', 'l1');
    await expect(api.duplicateReceipt('r1')).resolves.toBe('r2');
    await api.rereadReceipt('r1');

    expect(calls).toEqual([
      'POST /api/receipts/join/tok%2Fen',
      'POST /api/receipts/r1/share-token',
      'DELETE /api/receipts/r1/recipients/u3',
      'POST /api/receipts/r1/leave',
      'PUT /api/receipts/r1/lists/l1',
      'DELETE /api/receipts/r1/lists/l1',
      'POST /api/receipts/r1/duplicate',
      'POST /api/receipts/r1/reread',
    ]);
  });

  it('builds the photo URL and maps a 404', async () => {
    server.use(http.get(receiptPath, () => problem(404)));

    expect(api.photoUrl('r1')).toBe('/api/receipts/r1/photo');
    await expect(api.getReceipt('r1')).rejects.toBeInstanceOf(NotFoundError);
  });
});
