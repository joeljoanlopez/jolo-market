import { UnexpectedResponseError } from '@/shared/http/errors';
import type { HttpClient } from '@/shared/http/httpClient';

import type { ReceiptsApi } from '../application/ReceiptsApi';
import type {
  LineKind,
  LineProduct,
  LineQuantity,
  MonthlySpending,
  MyReceipts,
  QuantityUnit,
  Receipt,
  ReceiptLine,
  ReceiptListRef,
  ReceiptRole,
  ReceiptStatus,
  ReceiptSummary,
  ReceiptUser,
  SupermarketSpending,
} from '../domain/receipt';

/** Receipts API client (docs/architecture.md#http-api-draft, `/api/receipts` rows). */
export function createReceiptsApi(http: HttpClient): ReceiptsApi {
  const withList = (path: string, listId: string | null) =>
    listId === null ? path : `${path}?list=${encodeURIComponent(listId)}`;
  const receiptPath = (receiptId: string, rest = '') =>
    `/api/receipts/${encodeURIComponent(receiptId)}${rest}`;
  const linePath = (receiptId: string, lineId: string, rest = '') =>
    receiptPath(receiptId, `/lines/${encodeURIComponent(lineId)}${rest}`);

  return {
    async myReceipts(listId, options) {
      return toMyReceipts(await http.get(withList('/api/receipts', listId), options));
    },

    async spending(listId, options) {
      const json = object(
        await http.get(withList('/api/receipts/spending', listId), options),
        'spending',
      );
      return list(json.months, 'spending.months').map(toMonth);
    },

    async getReceipt(receiptId, options) {
      return toReceipt(await http.get(receiptPath(receiptId), options));
    },

    photoUrl(receiptId) {
      return receiptPath(receiptId, '/photo');
    },

    async uploadReceipt(supermarketId, photo, listId) {
      const form = new FormData();
      form.append('supermarketId', supermarketId);
      form.append('photo', photo, photo.name);
      if (listId !== null) {
        form.append('listId', listId);
      }
      return idOf(await http.postForm('/api/receipts', form));
    },

    async updateReceipt(receiptId, changes) {
      await http.patch(receiptPath(receiptId), changes);
    },

    async addLine(receiptId, line) {
      return idOf(await http.post(receiptPath(receiptId, '/lines'), line));
    },

    async updateLine(receiptId, lineId, changes) {
      await http.patch(linePath(receiptId, lineId), changes);
    },

    async removeLine(receiptId, lineId) {
      await http.delete(linePath(receiptId, lineId));
    },

    async linkLine(receiptId, lineId, productId) {
      await http.put(linePath(receiptId, lineId, '/product'), { productId });
    },

    async unlinkLine(receiptId, lineId) {
      await http.delete(linePath(receiptId, lineId, '/product'));
    },

    async confirmReceipt(receiptId) {
      await http.post(receiptPath(receiptId, '/confirm'));
    },

    async deleteReceipt(receiptId) {
      await http.delete(receiptPath(receiptId));
    },

    async joinReceipt(shareToken) {
      return idOf(await http.post(`/api/receipts/join/${encodeURIComponent(shareToken)}`));
    },

    async regenerateShareToken(receiptId) {
      const json = object(await http.post(receiptPath(receiptId, '/share-token')), 'shareToken');
      return string(json.shareToken, 'shareToken');
    },

    async removeRecipient(receiptId, userId) {
      await http.delete(receiptPath(receiptId, `/recipients/${encodeURIComponent(userId)}`));
    },

    async leaveReceipt(receiptId) {
      await http.post(receiptPath(receiptId, '/leave'));
    },

    async linkToList(receiptId, listId) {
      await http.put(receiptPath(receiptId, `/lists/${encodeURIComponent(listId)}`));
    },

    async unlinkFromList(receiptId, listId) {
      await http.delete(receiptPath(receiptId, `/lists/${encodeURIComponent(listId)}`));
    },

    async duplicateReceipt(receiptId) {
      return idOf(await http.post(receiptPath(receiptId, '/duplicate')));
    },

    async rereadReceipt(receiptId) {
      await http.post(receiptPath(receiptId, '/reread'));
    },
  };
}

type Json = Record<string, unknown>;

const statuses: readonly ReceiptStatus[] = ['reading', 'draft', 'confirmed'];
const roles: readonly ReceiptRole[] = ['owner', 'recipient', 'listMember'];
const kinds: readonly LineKind[] = ['product', 'discount'];
const units: readonly QuantityUnit[] = ['units', 'kg'];

function toMyReceipts(body: unknown): MyReceipts {
  const json = object(body, 'receipts');
  return {
    pending: list(json.pending, 'receipts.pending').map(toSummary),
    confirmed: list(json.confirmed, 'receipts.confirmed').map(toSummary),
  };
}

function toSummary(value: unknown): ReceiptSummary {
  const json = object(value, 'receipt');
  return { ...toBase(json), lists: list(json.lists, 'receipt.lists').map(toListRef) };
}

function toBase(json: Json): Omit<ReceiptSummary, 'lists'> {
  return {
    id: string(json.id, 'receipt.id'),
    status: oneOf(json.status, statuses, 'receipt.status'),
    supermarketId: string(json.supermarketId, 'receipt.supermarketId'),
    supermarketName: string(json.supermarketName, 'receipt.supermarketName'),
    date: nullable(json.date, (date) => string(date, 'receipt.date')),
    totalCents: nullable(json.totalCents, (cents) => integer(cents, 'receipt.totalCents')),
    owner: toUser(json.owner),
    uploadedAt: dateTime(json.uploadedAt, 'receipt.uploadedAt'),
  };
}

function toReceipt(body: unknown): Receipt {
  const json = object(body, 'receipt');
  return {
    ...toBase(json),
    role: oneOf(json.role, roles, 'receipt.role'),
    differenceCents: nullable(json.differenceCents, (cents) =>
      integer(cents, 'receipt.differenceCents'),
    ),
    lines: list(json.lines, 'receipt.lines').map(toLine),
    shareToken: nullable(json.shareToken, (token) => string(token, 'receipt.shareToken')),
    recipients: list(json.recipients, 'receipt.recipients').map(toUser),
    linkedLists: list(json.linkedLists, 'receipt.linkedLists').map(toListRef),
    lastRereadFailed: boolean(json.lastRereadFailed, 'receipt.lastRereadFailed'),
  };
}

function toLine(value: unknown): ReceiptLine {
  const json = object(value, 'line');
  return {
    id: string(json.id, 'line.id'),
    kind: oneOf(json.kind, kinds, 'line.kind'),
    text: string(json.text, 'line.text'),
    quantity: toQuantity(json.unit, json.quantity),
    amountCents: integer(json.amountCents, 'line.amountCents'),
    linkedProduct: nullable(json.linkedProduct, toProduct),
    suggestedProduct: nullable(json.suggestedProduct, toProduct),
  };
}

function toQuantity(unit: unknown, quantity: unknown): LineQuantity | null {
  if (unit === null && quantity === null) {
    return null;
  }
  return { unit: oneOf(unit, units, 'line.unit'), value: integer(quantity, 'line.quantity') };
}

function toProduct(value: unknown): LineProduct {
  const json = object(value, 'product');
  return {
    id: string(json.id, 'product.id'),
    name: nullable(json.name, (name) => string(name, 'product.name')),
    brand: nullable(json.brand, (brand) => string(brand, 'product.brand')),
    available: boolean(json.available, 'product.available'),
  };
}

function toUser(value: unknown): ReceiptUser {
  const json = object(value, 'user');
  return {
    id: string(json.id, 'user.id'),
    username: string(json.username, 'user.username'),
  };
}

function toListRef(value: unknown): ReceiptListRef {
  const json = object(value, 'list');
  return { id: string(json.id, 'list.id'), name: string(json.name, 'list.name') };
}

function toMonth(value: unknown): MonthlySpending {
  const json = object(value, 'month');
  return {
    month: string(json.month, 'month.month'),
    totalCents: integer(json.totalCents, 'month.totalCents'),
    supermarkets: list(json.supermarkets, 'month.supermarkets').map(toSupermarketSpending),
  };
}

function toSupermarketSpending(value: unknown): SupermarketSpending {
  const json = object(value, 'supermarket');
  return {
    supermarketId: string(json.supermarketId, 'supermarket.supermarketId'),
    supermarketName: string(json.supermarketName, 'supermarket.supermarketName'),
    totalCents: integer(json.totalCents, 'supermarket.totalCents'),
  };
}

function idOf(body: unknown): string {
  return string(object(body, 'created').id, 'id');
}

function object(value: unknown, field: string): Json {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    throw unexpected(field, value);
  }
  return value as Json;
}

function list(value: unknown, field: string): unknown[] {
  if (!Array.isArray(value)) {
    throw unexpected(field, value);
  }
  return value as unknown[];
}

function string(value: unknown, field: string): string {
  if (typeof value !== 'string') {
    throw unexpected(field, value);
  }
  return value;
}

function integer(value: unknown, field: string): number {
  if (typeof value !== 'number' || !Number.isInteger(value)) {
    throw unexpected(field, value);
  }
  return value;
}

function boolean(value: unknown, field: string): boolean {
  if (typeof value !== 'boolean') {
    throw unexpected(field, value);
  }
  return value;
}

function dateTime(value: unknown, field: string): Date {
  const date = new Date(string(value, field));
  if (Number.isNaN(date.getTime())) {
    throw unexpected(field, value);
  }
  return date;
}

function oneOf<T extends string>(value: unknown, allowed: readonly T[], field: string): T {
  const found = allowed.find((candidate) => candidate === value);
  if (found === undefined) {
    throw unexpected(field, value);
  }
  return found;
}

function nullable<T>(value: unknown, map: (value: unknown) => T): T | null {
  return value === null ? null : map(value);
}

function unexpected(field: string, value: unknown): UnexpectedResponseError {
  return new UnexpectedResponseError(
    `Unexpected ${field} in a receipts response: ${JSON.stringify(value)}`,
  );
}
