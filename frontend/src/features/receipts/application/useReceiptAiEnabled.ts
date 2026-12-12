import { useCurrentUser } from '@/features/auth/application/useCurrentUser';

/** The session says the receipt AI is configured, so a draft can be read again (PD-236); off until it is known. */
export function useReceiptAiEnabled(): boolean {
  const session = useCurrentUser();
  return session.status === 'authenticated' && session.user.receiptAiEnabled;
}
