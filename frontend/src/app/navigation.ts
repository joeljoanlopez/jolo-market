export type NavSection = 'lists' | 'search' | 'profile';

/** The routes of every section of the main navigation (PD-155, PD-163). */
export const navSections: Record<NavSection, { to: string; prefixes: string[] }> = {
  lists: { to: '/', prefixes: ['/lists', '/join'] },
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
