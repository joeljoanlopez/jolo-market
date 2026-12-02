import { useCurrentUser } from '@/features/auth/application/useCurrentUser';
import { HomePage } from '@/features/home/ui/components/HomePage';

/** Wires the home page to the session, so the `home` feature never imports `auth`. */
export function HomeRoute() {
  const session = useCurrentUser();

  return session.status === 'authenticated' ? <HomePage username={session.user.username} /> : null;
}
