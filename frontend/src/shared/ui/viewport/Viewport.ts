/** The size class of the browser window: from the `md` breakpoint up it counts as desktop (PD-159). */
export interface Viewport {
  isDesktop(): boolean;
  /** Calls `onChange` whenever the window crosses the breakpoint. Returns the unsubscribe function. */
  subscribe(onChange: () => void): () => void;
}
