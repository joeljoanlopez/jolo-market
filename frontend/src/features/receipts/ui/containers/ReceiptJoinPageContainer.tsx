import { Navigate, useParams } from 'react-router';

import { useJoinReceipt } from '../../application/useReceipt';
import { receiptPath } from '../../domain/receipt';
import { ReceiptJoinStatus } from '../components/ReceiptJoinStatus';

/** `/receipts/join/:token`: follows the receipt of a secret link, then opens it (PD-182). */
export function ReceiptJoinPageContainer() {
  const { token = '' } = useParams();
  const join = useJoinReceipt(token);

  switch (join.status) {
    case 'joined':
      // Replace, so Back does not follow again or land on a used link.
      return <Navigate to={receiptPath(join.receiptId)} replace />;
    case 'error':
      return <ReceiptJoinStatus status="error" onRetry={join.retry} />;
    case 'invalid':
    case 'joining':
      return <ReceiptJoinStatus status={join.status} />;
  }
}
