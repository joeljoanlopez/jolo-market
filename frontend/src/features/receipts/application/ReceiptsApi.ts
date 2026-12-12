import type {
  LineKind,
  MonthlySpending,
  MyReceipts,
  QuantityUnit,
  Receipt,
} from '../domain/receipt';

export interface CallOptions {
  signal?: AbortSignal;
}

export interface NewLine {
  kind: LineKind;
  text: string;
  /** Required for a product line, left out for a discount line. */
  unit?: QuantityUnit;
  /** Units, or thousandths of a kg. */
  quantity?: number;
  amountCents: number;
}

/** Only the fields sent change; unit and quantity go together. */
export interface LineChanges {
  text?: string;
  unit?: QuantityUnit;
  quantity?: number;
  amountCents?: number;
}

export interface ReceiptChanges {
  /** "YYYY-MM-DD". */
  date?: string;
  totalCents?: number;
}

/**
 * Port to the receipts API, implemented in infrastructure/. A receipt or list the user cannot
 * reach, and an owner-only action by anyone else, rejects with `NotFoundError` (PD-15, PD-184);
 * a receipt still being read with `ConflictError`; invalid input with `ValidationError`.
 */
export interface ReceiptsApi {
  /** The user's receipts, or with a list only those linked to it (PD-189, PD-190). */
  myReceipts(listId: string | null, options?: CallOptions): Promise<MyReceipts>;
  /** The personal spending, or the spending of a list (PD-185). */
  spending(listId: string | null, options?: CallOptions): Promise<MonthlySpending[]>;
  getReceipt(receiptId: string, options?: CallOptions): Promise<Receipt>;
  /** Where the browser loads the photo from. */
  photoUrl(receiptId: string): string;
  /** Resolves with the id of the new receipt, which is then being read (PD-65); a list links it at once (PD-189). */
  uploadReceipt(supermarketId: string, photo: File, listId: string | null): Promise<string>;
  updateReceipt(receiptId: string, changes: ReceiptChanges): Promise<void>;
  /** Resolves with the line id. */
  addLine(receiptId: string, line: NewLine): Promise<string>;
  updateLine(receiptId: string, lineId: string, changes: LineChanges): Promise<void>;
  removeLine(receiptId: string, lineId: string): Promise<void>;
  linkLine(receiptId: string, lineId: string, productId: string): Promise<void>;
  unlinkLine(receiptId: string, lineId: string): Promise<void>;
  confirmReceipt(receiptId: string): Promise<void>;
  /** The owner's only (PD-184). */
  deleteReceipt(receiptId: string): Promise<void>;
  /** Follows a receipt through its link; resolves with its id (PD-182). */
  joinReceipt(shareToken: string): Promise<string>;
  /** Resolves with the new token; the recipients stay. */
  regenerateShareToken(receiptId: string): Promise<string>;
  removeRecipient(receiptId: string, userId: string): Promise<void>;
  leaveReceipt(receiptId: string): Promise<void>;
  linkToList(receiptId: string, listId: string): Promise<void>;
  unlinkFromList(receiptId: string, listId: string): Promise<void>;
  /** Resolves with the id of the copy (PD-186). */
  duplicateReceipt(receiptId: string): Promise<string>;
  /**
   * Has the worker read a draft's photo again (PD-234); it is reading until then. Rejects with
   * `NotFoundError` without the receipt AI (PD-236) and with `ServerError` when it cannot be queued.
   */
  rereadReceipt(receiptId: string): Promise<void>;
}
