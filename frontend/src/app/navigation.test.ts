import { describe, expect, it } from 'vitest';

import { currentSection } from './navigation';

describe('currentSection (PD-163)', () => {
  it.each([
    ['/', 'lists'],
    ['/lists/42', 'lists'],
    ['/lists/42/receipts/7', 'lists'],
    ['/join/abc', 'lists'],
    ['/search', 'search'],
    ['/product/9', 'search'],
    ['/profile', 'profile'],
    ['/admin/users', undefined],
    ['/unknown', undefined],
  ])('%s belongs to %s', (pathname, section) => {
    expect(currentSection(pathname)).toBe(section);
  });
});
