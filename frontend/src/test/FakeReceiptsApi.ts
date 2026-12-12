import type {
  LineChanges,
  NewLine,
  ReceiptChanges,
  ReceiptsApi,
} from '@/features/receipts/application/ReceiptsApi';
import type {
  LineProduct,
  MonthlySpending,
  MyReceipts,
  Receipt,
  ReceiptLine,
  ReceiptListRef,
  ReceiptRole,
  ReceiptStatus,
  ReceiptSummary,
  ReceiptUser,
} from '@/features/receipts/domain/receipt';
import { ConflictError, NotFoundError, ValidationError } from '@/shared/http/errors';

import { FakeShoppingLists, MARIA } from './FakeShoppingLists';

export { MARIA };

export const PRODUCTS: Record<string, LineProduct & { supermarketId: string }> = {
  'product-milk': {
    id: 'product-milk',
    name: 'Leche entera',
    brand: 'Hacendado',
    available: true,
    supermarketId: 'mercadona',
  },
  'product-bread': {
    id: 'product-bread',
    name: 'Pan de molde',
    brand: 'Hacendado',
    available: true,
    supermarketId: 'mercadona',
  },
};

const names: Record<string, string> = { mercadona: 'Mercadona', aldi: 'Aldi' };

/** A stored receipt, as the API keeps it: the role and the owner-only fields are worked out per reader. */
export interface StoredReceipt {
  id: string;
  status: ReceiptStatus;
  supermarketId: string;
  date: string | null;
  totalCents: number | null;
  owner: ReceiptUser;
  uploadedAt: Date;
  lines: ReceiptLine[];
  shareToken: string;
  recipients: ReceiptUser[];
  linkedListIds: string[];
  duplicatedFrom: string | null;
  /** The last re-read read nothing (PD-238); any edit clears it. */
  lastRereadFailed: boolean;
}

function problem(status: number) {
  return { type: 'about:blank', title: 'Error', status };
}

const notFound = () => new NotFoundError(problem(404));

/**
 * In-memory receipts that follow the API rules the SPA relies on (PD-182 to PD-186): the owner,
 * the recipients and the members of a linked list reach a receipt (404 otherwise), owner-only
 * actions answer 404 to the rest, only a recipient by link can leave (409), a receipt being read
 * answers 409 to edits and duplication, and confirming needs a date and a total (422). A re-read
 * answers 404 without the receipt AI and 409 unless it is a draft (PD-234 to PD-236). It shares
 * the user and the lists of a `FakeShoppingLists`. `finishReading` plays the worker.
 */
export class FakeReceiptsApi implements ReceiptsApi {
  readonly receipts = new Map<string, StoredReceipt>();
  readonly uploads: { listId: string | null; supermarketId: string; fileName: string }[] = [];
  readonly calls: string[] = [];
  /** When set, every change rejects with it (reads still work). */
  changeError: Error | null = null;
  /** When set, every read rejects with it. */
  readError: Error | null = null;
  reads = 0;
  /** The session's `receiptAiEnabled`: without it a re-read is not found (PD-236). */
  receiptAiEnabled = true;
  private issued = 0;

  constructor(readonly lists: FakeShoppingLists = new FakeShoppingLists()) {}

  /** The user the calls are made as: the one of the lists fake. */
  get currentUser(): ReceiptUser {
    return this.lists.currentUser;
  }

  set currentUser(user: ReceiptUser) {
    this.lists.currentUser = user;
  }

  /** Adds a draft owned by `owner` (MARIA by default) and returns it. */
  seed(overrides: Partial<StoredReceipt> = {}): StoredReceipt {
    const id = overrides.id ?? this.nextId('receipt');
    const receipt: StoredReceipt = {
      id,
      status: 'draft',
      supermarketId: 'mercadona',
      date: null,
      totalCents: null,
      owner: MARIA,
      uploadedAt: new Date('2026-11-14T18:00:00Z'),
      lines: [],
      shareToken: `receipt-token-${id}`,
      recipients: [],
      linkedListIds: [],
      duplicatedFrom: null,
      lastRereadFailed: false,
      ...overrides,
    };
    this.receipts.set(id, receipt);
    return receipt;
  }

  /** The worker ends; `readNothing` on a re-read keeps the draft and tells it (PD-237, PD-238). */
  finishReading(receiptId: string, { readNothing = false } = {}): void {
    const receipt = this.receipts.get(receiptId);
    if (receipt !== undefined) {
      receipt.status = 'draft';
      receipt.lastRereadFailed = readNothing;
    }
  }

  myReceipts(listId: string | null): Promise<MyReceipts> {
    this.reads++;
    if (this.readError !== null) {
      return Promise.reject(this.readError);
    }
    if (listId !== null && !this.userLists().includes(listId)) {
      return Promise.reject(notFound());
    }
    const shown = [...this.receipts.values()].filter((receipt) =>
      listId === null ? this.roleIn(receipt) !== null : receipt.linkedListIds.includes(listId),
    );
    const byUpload = (a: ReceiptSummary, b: ReceiptSummary) =>
      b.uploadedAt.getTime() - a.uploadedAt.getTime();
    const byDate = (a: ReceiptSummary, b: ReceiptSummary) =>
      (b.date ?? '').localeCompare(a.date ?? '') || byUpload(a, b);
    const summaries = shown.map((receipt) => this.summary(receipt));
    return Promise.resolve({
      pending: summaries.filter((receipt) => receipt.status !== 'confirmed').sort(byUpload),
      confirmed: summaries.filter((receipt) => receipt.status === 'confirmed').sort(byDate),
    });
  }

  spending(listId: string | null): Promise<MonthlySpending[]> {
    if (this.readError !== null) {
      return Promise.reject(this.readError);
    }
    if (listId !== null && !this.userLists().includes(listId)) {
      return Promise.reject(notFound());
    }
    const copiedByMe = new Set(
      [...this.receipts.values()]
        .filter((receipt) => receipt.owner.id === this.currentUser.id)
        .map((receipt) => receipt.duplicatedFrom),
    );
    const counted = [...this.receipts.values()].filter((receipt) =>
      listId === null
        ? this.roleIn(receipt) !== null && !copiedByMe.has(receipt.id)
        : receipt.linkedListIds.includes(listId),
    );
    const months = new Map<string, Map<string, number>>();
    for (const receipt of counted) {
      if (receipt.status !== 'confirmed' || receipt.date === null) {
        continue;
      }
      const month = receipt.date.slice(0, 7);
      const bySupermarket = months.get(month) ?? new Map<string, number>();
      bySupermarket.set(
        receipt.supermarketId,
        (bySupermarket.get(receipt.supermarketId) ?? 0) + (receipt.totalCents ?? 0),
      );
      months.set(month, bySupermarket);
    }
    return Promise.resolve(
      [...months.entries()]
        .sort(([a], [b]) => b.localeCompare(a))
        .map(([month, bySupermarket]) => {
          const supermarkets = [...bySupermarket.entries()]
            .map(([supermarketId, totalCents]) => ({
              supermarketId,
              supermarketName: names[supermarketId] ?? supermarketId,
              totalCents,
            }))
            .sort((a, b) => a.supermarketName.localeCompare(b.supermarketName));
          return {
            month,
            totalCents: supermarkets.reduce((sum, s) => sum + s.totalCents, 0),
            supermarkets,
          };
        }),
    );
  }

  getReceipt(receiptId: string): Promise<Receipt> {
    this.reads++;
    if (this.readError !== null) {
      return Promise.reject(this.readError);
    }
    try {
      const receipt = this.reachable(receiptId);
      return Promise.resolve(structuredClone(this.view(receipt)));
    } catch (error) {
      return Promise.reject(error instanceof Error ? error : new Error(String(error)));
    }
  }

  photoUrl(receiptId: string): string {
    return `/api/receipts/${receiptId}/photo`;
  }

  uploadReceipt(supermarketId: string, photo: File, listId: string | null): Promise<string> {
    return this.change(`upload ${supermarketId}`, () => {
      if (listId !== null && !this.userLists().includes(listId)) {
        throw notFound();
      }
      this.uploads.push({ listId, supermarketId, fileName: photo.name });
      return this.seed({
        supermarketId,
        status: 'reading',
        owner: this.currentUser,
        linkedListIds: listId === null ? [] : [listId],
      }).id;
    });
  }

  updateReceipt(receiptId: string, changes: ReceiptChanges): Promise<void> {
    return this.edit(receiptId, `update ${JSON.stringify(changes)}`, (receipt) => {
      receipt.date = changes.date ?? receipt.date;
      receipt.totalCents = changes.totalCents ?? receipt.totalCents;
    });
  }

  addLine(receiptId: string, line: NewLine): Promise<string> {
    const id = this.nextId('line');
    return this.edit(receiptId, `add ${line.text}`, (receipt) => {
      receipt.lines.push({
        id,
        kind: line.kind,
        text: line.text,
        quantity:
          line.unit === undefined || line.quantity === undefined
            ? null
            : { unit: line.unit, value: line.quantity },
        amountCents: line.amountCents,
        linkedProduct: null,
        suggestedProduct: null,
      });
    }).then(() => id);
  }

  updateLine(receiptId: string, lineId: string, changes: LineChanges): Promise<void> {
    return this.edit(receiptId, `updateLine ${lineId} ${JSON.stringify(changes)}`, (receipt) => {
      const line = this.line(receipt, lineId);
      line.text = changes.text ?? line.text;
      line.amountCents = changes.amountCents ?? line.amountCents;
      if (changes.unit !== undefined && changes.quantity !== undefined) {
        line.quantity = { unit: changes.unit, value: changes.quantity };
      }
    });
  }

  removeLine(receiptId: string, lineId: string): Promise<void> {
    return this.edit(receiptId, `removeLine ${lineId}`, (receipt) => {
      this.line(receipt, lineId);
      receipt.lines = receipt.lines.filter((line) => line.id !== lineId);
    });
  }

  linkLine(receiptId: string, lineId: string, productId: string): Promise<void> {
    return this.edit(receiptId, `link ${lineId} ${productId}`, (receipt) => {
      const product = PRODUCTS[productId];
      if (product === undefined || product.supermarketId !== receipt.supermarketId) {
        throw new ValidationError(problem(422));
      }
      const line = this.line(receipt, lineId);
      line.linkedProduct = {
        id: product.id,
        name: product.name,
        brand: product.brand,
        available: product.available,
      };
      line.suggestedProduct = null;
    });
  }

  unlinkLine(receiptId: string, lineId: string): Promise<void> {
    return this.edit(receiptId, `unlink ${lineId}`, (receipt) => {
      const line = this.line(receipt, lineId);
      line.linkedProduct = null;
      line.suggestedProduct = null;
    });
  }

  confirmReceipt(receiptId: string): Promise<void> {
    return this.edit(receiptId, `confirm ${receiptId}`, (receipt) => {
      if (receipt.date === null || receipt.totalCents === null) {
        throw new ValidationError(problem(422));
      }
      receipt.status = 'confirmed';
    });
  }

  deleteReceipt(receiptId: string): Promise<void> {
    return this.ownerChange(receiptId, `delete ${receiptId}`, (receipt) => {
      this.receipts.delete(receipt.id);
    });
  }

  joinReceipt(shareToken: string): Promise<string> {
    return this.change(`join ${shareToken}`, () => {
      const receipt = [...this.receipts.values()].find(
        (candidate) => candidate.shareToken === shareToken,
      );
      if (receipt === undefined) {
        throw notFound();
      }
      if (!this.isOwner(receipt) && !this.isRecipient(receipt)) {
        receipt.recipients.push(this.currentUser);
      }
      return receipt.id;
    });
  }

  regenerateShareToken(receiptId: string): Promise<string> {
    return this.ownerChange(receiptId, `regenerate ${receiptId}`, (receipt) => {
      receipt.shareToken = `receipt-token-${this.nextId('regenerated')}`;
      return receipt.shareToken;
    });
  }

  removeRecipient(receiptId: string, userId: string): Promise<void> {
    return this.ownerChange(receiptId, `removeRecipient ${userId}`, (receipt) => {
      if (!receipt.recipients.some((user) => user.id === userId)) {
        throw notFound();
      }
      receipt.recipients = receipt.recipients.filter((user) => user.id !== userId);
    });
  }

  leaveReceipt(receiptId: string): Promise<void> {
    return this.change(`leave ${receiptId}`, () => {
      const receipt = this.reachable(receiptId);
      if (!this.isRecipient(receipt)) {
        throw new ConflictError(problem(409));
      }
      receipt.recipients = receipt.recipients.filter((user) => user.id !== this.currentUser.id);
    });
  }

  linkToList(receiptId: string, listId: string): Promise<void> {
    return this.ownerChange(receiptId, `link ${receiptId} ${listId}`, (receipt) => {
      if (!this.userLists().includes(listId)) {
        throw notFound();
      }
      if (!receipt.linkedListIds.includes(listId)) {
        receipt.linkedListIds.push(listId);
      }
    });
  }

  unlinkFromList(receiptId: string, listId: string): Promise<void> {
    return this.ownerChange(receiptId, `unlink ${receiptId} ${listId}`, (receipt) => {
      receipt.linkedListIds = receipt.linkedListIds.filter((id) => id !== listId);
    });
  }

  duplicateReceipt(receiptId: string): Promise<string> {
    return this.change(`duplicate ${receiptId}`, () => {
      const receipt = this.reachable(receiptId);
      if (receipt.status === 'reading') {
        throw new ConflictError(problem(409));
      }
      return this.seed({
        status: receipt.status,
        supermarketId: receipt.supermarketId,
        date: receipt.date,
        totalCents: receipt.totalCents,
        owner: this.currentUser,
        lines: structuredClone(receipt.lines),
        duplicatedFrom: receipt.id,
      }).id;
    });
  }

  rereadReceipt(receiptId: string): Promise<void> {
    return this.change(`reread ${receiptId}`, () => {
      const receipt = this.reachable(receiptId);
      if (!this.receiptAiEnabled) {
        throw notFound();
      }
      if (receipt.status !== 'draft') {
        throw new ConflictError(problem(409));
      }
      receipt.status = 'reading';
      receipt.lastRereadFailed = false;
    });
  }

  private summary(receipt: StoredReceipt): ReceiptSummary {
    const mine = this.userLists();
    return {
      ...this.base(receipt),
      lists: receipt.linkedListIds
        .filter((listId) => mine.includes(listId))
        .map((listId) => this.listRef(listId)),
    };
  }

  private view(receipt: StoredReceipt): Receipt {
    const role = this.roleIn(receipt) ?? 'listMember';
    const owner = role === 'owner';
    return {
      ...this.base(receipt),
      role,
      differenceCents: this.difference(receipt),
      lines: receipt.lines,
      shareToken: owner ? receipt.shareToken : null,
      recipients: owner ? [...receipt.recipients] : [],
      linkedLists: owner ? receipt.linkedListIds.map((listId) => this.listRef(listId)) : [],
      lastRereadFailed: receipt.lastRereadFailed,
    };
  }

  private base(receipt: StoredReceipt) {
    return {
      id: receipt.id,
      status: receipt.status,
      supermarketId: receipt.supermarketId,
      supermarketName: names[receipt.supermarketId] ?? receipt.supermarketId,
      date: receipt.date,
      totalCents: receipt.totalCents,
      owner: receipt.owner,
      uploadedAt: receipt.uploadedAt,
    };
  }

  private listRef(listId: string): ReceiptListRef {
    return { id: listId, name: this.lists.lists.get(listId)?.name ?? listId };
  }

  private difference(receipt: StoredReceipt): number | null {
    if (receipt.totalCents === null) {
      return null;
    }
    const lines = receipt.lines.reduce(
      (sum, line) => sum + (line.kind === 'product' ? line.amountCents : -line.amountCents),
      0,
    );
    return lines - receipt.totalCents;
  }

  private edit(
    receiptId: string,
    call: string,
    apply: (receipt: StoredReceipt) => void,
  ): Promise<void> {
    return this.change(call, () => {
      const receipt = this.reachable(receiptId);
      if (receipt.status === 'reading') {
        throw new ConflictError(problem(409));
      }
      apply(receipt);
      receipt.lastRereadFailed = false;
    });
  }

  private ownerChange<T>(
    receiptId: string,
    call: string,
    apply: (receipt: StoredReceipt) => T,
  ): Promise<T> {
    return this.change(call, () => {
      const receipt = this.reachable(receiptId);
      if (!this.isOwner(receipt)) {
        throw notFound();
      }
      return apply(receipt);
    });
  }

  private change<T>(call: string, apply: () => T): Promise<T> {
    this.calls.push(call);
    if (this.changeError !== null) {
      return Promise.reject(this.changeError);
    }
    try {
      return Promise.resolve(apply());
    } catch (error) {
      return Promise.reject(error instanceof Error ? error : new Error(String(error)));
    }
  }

  private line(receipt: StoredReceipt, lineId: string): ReceiptLine {
    const line = receipt.lines.find((candidate) => candidate.id === lineId);
    if (line === undefined) {
      throw notFound();
    }
    return line;
  }

  private reachable(receiptId: string): StoredReceipt {
    const receipt = this.receipts.get(receiptId);
    if (receipt === undefined || this.roleIn(receipt) === null) {
      throw notFound();
    }
    return receipt;
  }

  private roleIn(receipt: StoredReceipt): ReceiptRole | null {
    if (this.isOwner(receipt)) {
      return 'owner';
    }
    if (this.isRecipient(receipt)) {
      return 'recipient';
    }
    const mine = this.userLists();
    return receipt.linkedListIds.some((listId) => mine.includes(listId)) ? 'listMember' : null;
  }

  private isOwner(receipt: StoredReceipt): boolean {
    return receipt.owner.id === this.currentUser.id;
  }

  private isRecipient(receipt: StoredReceipt): boolean {
    return receipt.recipients.some((user) => user.id === this.currentUser.id);
  }

  /** The ids of the lists the current user owns or has joined. */
  private userLists(): string[] {
    const me = this.currentUser.id;
    return [...this.lists.lists.values()]
      .filter((list) => list.owner.id === me || list.members.some((member) => member.id === me))
      .map((list) => list.id);
  }

  private nextId(prefix: string): string {
    this.issued++;
    return `${prefix}-${String(this.issued)}`;
  }
}
