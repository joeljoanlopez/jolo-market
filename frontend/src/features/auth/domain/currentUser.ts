export type Role = 'ADMIN' | 'USER';

/** The user of a fully authenticated session (login + 2FA). */
export interface CurrentUser {
  id: string;
  username: string;
  role: Role;
  /** GitHub is configured, so the suggestions section exists (PD-205). */
  suggestionsEnabled: boolean;
  /** The transcription AI is configured too, so the form can record voice notes (PD-207). */
  voiceNotesEnabled: boolean;
  /** The issue AI is configured too, so suggestions show their rewrite and "Reintentar" (PD-227). */
  issueRewriteEnabled: boolean;
  /** The receipt AI is configured, so a draft receipt can be read again (PD-236). */
  receiptAiEnabled: boolean;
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
