import { describe, expect, it, vi } from 'vitest';

import { createMatchMediaViewport } from './matchMediaViewport';

function fakeMedia(matches: boolean) {
  const listeners = new Set<() => void>();
  const query = {
    matches,
    addEventListener: (_type: string, listener: () => void) => listeners.add(listener),
    removeEventListener: (_type: string, listener: () => void) => listeners.delete(listener),
  } as unknown as MediaQueryList;
  const matchMedia = vi.fn(() => query);
  return { matchMedia, listeners };
}

describe('createMatchMediaViewport', () => {
  it('asks for the md breakpoint', () => {
    const { matchMedia } = fakeMedia(true);

    expect(createMatchMediaViewport(matchMedia).isDesktop()).toBe(true);
    expect(matchMedia).toHaveBeenCalledWith('(min-width: 48rem)');
  });

  it('counts as a phone when the window is narrower', () => {
    expect(createMatchMediaViewport(fakeMedia(false).matchMedia).isDesktop()).toBe(false);
  });

  it('counts as a phone without matchMedia', () => {
    const viewport = createMatchMediaViewport(undefined);

    expect(viewport.isDesktop()).toBe(false);
    expect(() => {
      viewport.subscribe(() => undefined)();
    }).not.toThrow();
  });

  it('notifies changes until unsubscribed', () => {
    const { matchMedia, listeners } = fakeMedia(false);
    const onChange = vi.fn();

    const unsubscribe = createMatchMediaViewport(matchMedia).subscribe(onChange);
    listeners.forEach((listener) => {
      listener();
    });
    unsubscribe();

    expect(onChange).toHaveBeenCalledOnce();
    expect(listeners.size).toBe(0);
  });
});
