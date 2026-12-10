import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

import type { ReceiptSummary } from '../../domain/receipt';

interface ReceiptOwnerNoteProps {
  receipt: ReceiptSummary;
  /** The user's own receipts say nothing; shared ones say whose they are (PD-190). */
  currentUserId: string | null;
}

/** Whose a shared receipt is and, when it arrives through lists, which ones (PD-190). */
export function ReceiptOwnerNote({ receipt, currentUserId }: ReceiptOwnerNoteProps) {
  const { t } = useTranslation();

  if (receipt.owner.id === currentUserId) {
    return null;
  }

  return (
    <Text as="span" size="sm" tone="muted">
      {receipt.lists.length === 0
        ? t('receipts.shared.by', { username: receipt.owner.username })
        : t('receipts.shared.byThrough', {
            username: receipt.owner.username,
            lists: receipt.lists.map((list) => list.name).join(', '),
          })}
    </Text>
  );
}
