import { useThemePreference } from '@/features/theme/application/useThemePreference';

import { useCurrentUser } from '../../application/useCurrentUser';
import { useLogout } from '../../application/useLogout';
import { isAdmin } from '../../domain/currentUser';
import { UserMenu } from '../components/UserMenu';

/** The avatar menu of the app bars: the session, the theme and logout. */
export function UserMenuContainer() {
  const session = useCurrentUser();
  const logout = useLogout();
  const { preference, setPreference } = useThemePreference();

  if (session.status !== 'authenticated') {
    return null;
  }

  return (
    <UserMenu
      username={session.user.username}
      showAdminLinks={isAdmin(session.user)}
      showSuggestions={session.user.suggestionsEnabled}
      theme={preference}
      pending={logout.pending}
      failed={logout.failed}
      onThemeChange={setPreference}
      onLogOut={logout.logOut}
    />
  );
}
