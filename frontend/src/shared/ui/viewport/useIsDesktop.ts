import { use, useSyncExternalStore } from 'react';

import { ViewportContext } from './viewportContext';

/** Whether the window is at least as wide as the `md` breakpoint, live. */
export function useIsDesktop(): boolean {
  const viewport = use(ViewportContext);
  return useSyncExternalStore(
    (onChange) => viewport.subscribe(onChange),
    () => viewport.isDesktop(),
  );
}
