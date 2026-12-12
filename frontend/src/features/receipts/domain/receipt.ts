/** Receipt lifecycle (PD-65): read by the worker, reviewed as a draft, then confirmed. */
export type ReceiptStatus = 'reading' | 'draft' | 'confirmed';

export type LineKind = 'product' | 'discount';

export type QuantityUnit = 'units' | 'kg';

/** Whole units, or a weight in thousandths of a kg (PD-66). */
export interface LineQuantity {
  unit: QuantityUnit;
  value: number;
}

export interface ReceiptUser {
  id: string;
  username: string;
}

/** A linked or suggested product. `name` is null when the catalog no longer knows it. */
export interface LineProduct {
  id: string;
  name: string | null;
  brand: string | null;
  available: boolean;
}

export interface ReceiptLine {
  id: string;
  kind: LineKind;
  /** The text as printed. */
  text: string;
  /** Null for a discount line. */
  quantity: LineQuantity | null;
  amountCents: number;
  linkedProduct: LineProduct | null;
  /** Shown, but not linked until a member accepts it (PD-67). */
  suggestedProduct: LineProduct | null;
}

/** How the current user reaches a receipt: its owner, a follower by link, or a member of a linked list (PD-182 to PD-184). */
export type ReceiptRole = 'owner' | 'recipient' | 'listMember';

export interface ReceiptListRef {
  id: string;
  name: string;
}

interface ReceiptBase {
  id: string;
  status: ReceiptStatus;
  supermarketId: string;
  supermarketName: string;
  /** "YYYY-MM-DD", a day in Madrid; null until it is read or typed. */
  date: string | null;
  totalCents: number | null;
  owner: ReceiptUser;
  uploadedAt: Date;
}

/** A row of the user's receipts (PD-190). */
export interface ReceiptSummary extends ReceiptBase {
  /** The user's lists the receipt is linked to; for a shared one, those it arrives through. */
  lists: ReceiptListRef[];
}

export interface Receipt extends ReceiptBase {
  role: ReceiptRole;
  /** Products − discounts − total; null without a total (PD-66). */
  differenceCents: number | null;
  lines: ReceiptLine[];
  /** The secret of its link; the owner's only (PD-182). */
  shareToken: string | null;
  /** Who follows it by link; empty for anyone but the owner. */
  recipients: ReceiptUser[];
  /** The owner's lists it is linked to; empty for anyone but the owner (PD-183). */
  linkedLists: ReceiptListRef[];
  /** The last re-read read nothing, so the previous draft was kept (PD-238). */
  lastRereadFailed: boolean;
}

/** The receipts the user reaches, own and shared together (PD-190), or those of one list (PD-189). */
export interface MyReceipts {
  /** Still being read, or drafts waiting for review: newest upload first. */
  pending: ReceiptSummary[];
  /** Newest receipt first. */
  confirmed: ReceiptSummary[];
}

export interface SupermarketSpending {
  supermarketId: string;
  supermarketName: string;
  totalCents: number;
}

/** What was spent in one month, by receipt date: personally or by one list (PD-185). */
export interface MonthlySpending {
  /** "YYYY-MM". */
  month: string;
  totalCents: number;
  supermarkets: SupermarketSpending[];
}

/** The symbol shown for each unit ("ud", "kg"). It is UI copy, so callers read it from the translation files. */
export type QuantitySymbols = Record<QuantityUnit, string>;

const kilograms = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 3 });
const month = new Intl.DateTimeFormat('es-ES', { month: 'long', timeZone: 'UTC' });

/** { units, 2 } → "2 ud"; { kg, 532 } → "0,532 kg". */
export function formatLineQuantity(quantity: LineQuantity, symbols: QuantitySymbols): string {
  const amount = quantity.unit === 'kg' ? kilograms.format(quantity.value / 1000) : quantity.value;
  return `${String(amount)} ${symbols[quantity.unit]}`;
}

/** "2026-11" → "noviembre 2026". */
export function formatMonth(yearMonth: string): string {
  const [year = '', monthNumber = ''] = yearMonth.split('-');
  const date = new Date(Date.UTC(Number(year), Number(monthNumber) - 1, 1));
  return `${month.format(date)} ${year}`;
}

/** The review warns when products minus discounts are not the total; it still confirms (PD-66). */
export function hasDifference(receipt: Receipt): boolean {
  return receipt.differenceCents !== null && receipt.differenceCents !== 0;
}

/** The page a share link opens (PD-182). */
export function receiptJoinPath(shareToken: string): string {
  return `/receipts/join/${encodeURIComponent(shareToken)}`;
}

/** Where a receipt opens, keeping the list the user came from (PD-189). */
export function receiptPath(receiptId: string, listId: string | null = null): string {
  const path = `/receipts/${encodeURIComponent(receiptId)}`;
  return listId === null ? path : `${path}?list=${encodeURIComponent(listId)}`;
}

/** The user's receipts, or those of one list (PD-189). */
export function receiptsPath(listId: string | null = null): string {
  return listId === null ? '/receipts' : `/receipts?list=${encodeURIComponent(listId)}`;
}

/** While one is still being read, the page polls for it to become a draft (PD-65, PD-190). */
export function isReadingAny(receipts: readonly ReceiptSummary[]): boolean {
  return receipts.some((receipt) => receipt.status === 'reading');
}

/** PD-68: one photo of up to 10 MB. */
export const MAX_PHOTO_BYTES = 10 * 1024 * 1024;
const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/** Why a file cannot be uploaded, checked before sending it; the API checks again. */
export function photoProblem(file: { type: string; size: number }): 'type' | 'size' | null {
  if (!PHOTO_TYPES.includes(file.type)) {
    return 'type';
  }
  return file.size > MAX_PHOTO_BYTES ? 'size' : null;
}

/** "2026-11-04" → "04/11/2026". */
export function formatReceiptDate(date: string): string {
  const [year = '', monthNumber = '', day = ''] = date.split('-');
  return `${day}/${monthNumber}/${year}`;
}

/** "12,34" or "12.34" → 1234; null for anything that is not a positive amount with up to two decimals. */
export function centsFromEuros(text: string): number | null {
  const match = /^(\d+)(?:[.,](\d{1,2}))?$/.exec(text.trim());
  if (match === null) {
    return null;
  }
  const cents = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
  return cents > 0 ? cents : null;
}

/** 1234 → "12,34", the form centsFromEuros reads. */
export function eurosFromCents(cents: number): string {
  return `${String(Math.floor(cents / 100))},${String(cents % 100).padStart(2, '0')}`;
}

/** Units 1–999, or kg 0,001–99,999 as thousandths (PD-66); null otherwise. */
export function quantityFromInput(unit: QuantityUnit, text: string): LineQuantity | null {
  const trimmed = text.trim();
  if (unit === 'units') {
    const units = /^\d+$/.test(trimmed) ? Number(trimmed) : 0;
    return units >= 1 && units <= 999 ? { unit, value: units } : null;
  }
  const match = /^(\d+)(?:[.,](\d{1,3}))?$/.exec(trimmed);
  if (match === null) {
    return null;
  }
  const thousandths = Number(match[1]) * 1000 + Number((match[2] ?? '').padEnd(3, '0'));
  return thousandths >= 1 && thousandths <= 99_999 ? { unit, value: thousandths } : null;
}

/** The form quantityFromInput reads: "2", or "0,532" for kg. */
export function inputFromQuantity(quantity: LineQuantity): string {
  return quantity.unit === 'units'
    ? String(quantity.value)
    : kilograms.format(quantity.value / 1000);
}
