export type NavSection = 'lists' | 'recipes' | 'receipts' | 'search' | 'profile';

/** The routes of every section of the main navigation, in their order (PD-155, PD-163, PD-172, PD-188). */
export const navSections: Record<NavSection, { to: string; prefixes: string[] }> = {
  lists: { to: '/', prefixes: ['/lists', '/join'] },
  recipes: { to: '/recipes', prefixes: ['/recipes'] },
  receipts: { to: '/receipts', prefixes: ['/receipts'] },
  search: { to: '/search', prefixes: ['/search', '/product'] },
  profile: { to: '/profile', prefixes: ['/profile'] },
};

/** The section a page belongs to, or `undefined` for pages outside the navigation. */
export function currentSection(pathname: string): NavSection | undefined {
  if (pathname === '/') {
    return 'lists';
  }
  return (Object.keys(navSections) as NavSection[]).find((section) =>
    navSections[section].prefixes.some(
      (prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`),
    ),
  );
}

/** Pages shown without a session, which have no navigation (PD-155). */
export function isPublicPath(pathname: string): boolean {
  return (
    pathname === '/login' ||
    pathname === '/setup' ||
    pathname === '/activate' ||
    pathname.startsWith('/activate/')
  );
}

/** Home, the open list and search use the full width; everything else a comfortable one (PD-156). */
export function contentWidth(pathname: string): 'wide' | 'narrow' {
  const wide = pathname === '/' || pathname === '/search' || /^\/lists\/[^/]+$/.test(pathname);
  return wide ? 'wide' : 'narrow';
}
