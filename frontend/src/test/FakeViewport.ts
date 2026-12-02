import type { Viewport } from '@/shared/ui/viewport/Viewport';

/** A window whose size class the test can change. */
export class FakeViewport implements Viewport {
  private readonly listeners = new Set<() => void>();

  constructor(private desktop = false) {}

  isDesktop(): boolean {
    return this.desktop;
  }

  subscribe(onChange: () => void): () => void {
    this.listeners.add(onChange);
    return () => {
      this.listeners.delete(onChange);
    };
  }

  /** Resizes the window across the breakpoint. */
  switchTo(desktop: boolean): void {
    this.desktop = desktop;
    this.listeners.forEach((listener) => {
      listener();
    });
  }
}
