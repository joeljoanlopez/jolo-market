import { Navigate, useParams } from 'react-router';

/** Receipts used to live under their list; old links open the receipt where it lives now (PD-188). */
export function OldReceiptRedirect() {
  const { receiptId = '' } = useParams();
  return <Navigate to={`/receipts/${encodeURIComponent(receiptId)}`} replace />;
}
