export type Role = 'ADMIN' | 'USER';

/** The user of a fully authenticated session (login + 2FA). */
export interface CurrentUser {
  id: string;
  username: string;
  role: Role;
}

export function isAdmin(user: CurrentUser): boolean {
  return user.role === 'ADMIN';
}

/** The letters of the avatar: the first of up to two words of the username, uppercase. */
export function initialsOf(username: string): string {
  const initials = username
    .split(/[\s._-]+/)
    .filter((word) => word !== '')
    .slice(0, 2)
    .map((word) => word.charAt(0).toUpperCase())
    .join('');
  return initials === '' ? '?' : initials;
}
