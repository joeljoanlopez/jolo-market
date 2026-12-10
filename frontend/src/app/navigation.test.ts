import { describe, expect, it } from 'vitest';

import { contentWidth, currentSection, isPublicPath } from './navigation';

describe('currentSection (PD-163, PD-172, PD-188)', () => {
  it.each([
    ['/', 'lists'],
    ['/lists/42', 'lists'],
    ['/receipts', 'receipts'],
    ['/receipts/7', 'receipts'],
    ['/receipts/join/abc', 'receipts'],
    ['/join/abc', 'lists'],
    ['/recipes', 'recipes'],
    ['/recipes/7', 'recipes'],
    ['/recipes/join/abc', 'recipes'],
    ['/search', 'search'],
    ['/product/9', 'search'],
    ['/profile', 'profile'],
    ['/admin/users', undefined],
    ['/unknown', undefined],
  ])('%s belongs to %s', (pathname, section) => {
    expect(currentSection(pathname)).toBe(section);
  });
});

describe('contentWidth (PD-156)', () => {
  it.each([
    ['/', 'wide'],
    ['/search', 'wide'],
    ['/lists/42', 'wide'],
    ['/receipts', 'narrow'],
    ['/receipts/7', 'narrow'],
    ['/product/9', 'narrow'],
    ['/profile', 'narrow'],
    ['/admin/users', 'narrow'],
    ['/login', 'narrow'],
  ])('%s uses a %s content area', (pathname, width) => {
    expect(contentWidth(pathname)).toBe(width);
  });
});

describe('isPublicPath (PD-155)', () => {
  it.each([
    ['/login', true],
    ['/setup', true],
    ['/activate/abc', true],
    ['/', false],
    ['/search', false],
    ['/join/abc', false],
  ])('%s is public: %s', (pathname, expected) => {
    expect(isPublicPath(pathname)).toBe(expected);
  });
});
