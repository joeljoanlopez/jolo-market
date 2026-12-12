import { describe, expect, it } from 'vitest';

import { initialsOf, isAdmin } from './currentUser';

const flags = {
  suggestionsEnabled: false,
  voiceNotesEnabled: false,
  issueRewriteEnabled: false,
  receiptAiEnabled: false,
};

describe('isAdmin', () => {
  it('is true for an ADMIN and false for a USER', () => {
    expect(isAdmin({ id: '1', username: 'admin', role: 'ADMIN', ...flags })).toBe(true);
    expect(isAdmin({ id: '2', username: 'maria', role: 'USER', ...flags })).toBe(false);
  });
});

describe('initialsOf', () => {
  it.each([
    ['maria', 'M'],
    ['ana.lopez', 'AL'],
    ['joan_pau-serra', 'JP'],
    ['  ', '?'],
  ])('shows %s as %s', (username, initials) => {
    expect(initialsOf(username)).toBe(initials);
  });
});
