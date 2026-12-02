import type { Viewport } from './Viewport';

/** Tailwind's `md` breakpoint (48rem); the theme does not override the breakpoints. */
const DESKTOP_QUERY = '(min-width: 48rem)';

type MatchMedia = (query: string) => MediaQueryList;

function browserMatchMedia(): MatchMedia | undefined {
  return typeof window.matchMedia === 'function' ? window.matchMedia.bind(window) : undefined;
}

/** Reads the `md` breakpoint. Without matchMedia the window counts as a phone. */
export function createMatchMediaViewport(
  matchMedia: MatchMedia | undefined = browserMatchMedia(),
): Viewport {
  return {
    isDesktop() {
      return matchMedia?.(DESKTOP_QUERY).matches ?? false;
    },
    subscribe(onChange) {
      if (matchMedia === undefined) {
        return () => undefined;
      }
      const query = matchMedia(DESKTOP_QUERY);
      query.addEventListener('change', onChange);
      return () => {
        query.removeEventListener('change', onChange);
      };
    },
  };
}
