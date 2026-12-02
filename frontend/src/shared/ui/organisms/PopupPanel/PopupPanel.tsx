import { useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';

import { Sheet } from '@/shared/ui/molecules/Sheet/Sheet';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

interface PopupPanelProps {
  /** The accessible name of the button that opens the panel. */
  triggerLabel: string;
  /** What the button shows: an icon or initials. */
  trigger: ReactNode;
  triggerClassName: string;
  panelLabel: string;
  closeLabel: string;
  /** Receives `close`, which also gives the focus back to the button. */
  children: (close: () => void) => ReactNode;
}

const FOCUSABLE = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';

/**
 * A button that opens a panel: a bottom sheet below `md` and a dropdown from `md` up (PD-159).
 * It closes with Escape and outside, and gives the focus back to its button.
 */
export function PopupPanel({
  triggerLabel,
  trigger,
  triggerClassName,
  panelLabel,
  closeLabel,
  children,
}: PopupPanelProps) {
  const desktop = useIsDesktop();
  const [open, setOpen] = useState(false);
  const container = useRef<HTMLDivElement>(null);
  const dropdown = useRef<HTMLDivElement>(null);
  const button = useRef<HTMLButtonElement>(null);

  // Counts the closings that give the focus back, so the effect runs after the panel is gone.
  const [focusReturns, setFocusReturns] = useState(0);

  function close() {
    setOpen(false);
    setFocusReturns((count) => count + 1);
  }

  useEffect(() => {
    if (focusReturns > 0) {
      button.current?.focus();
    }
  }, [focusReturns]);

  useEffect(() => {
    if (!open || !desktop) {
      return undefined;
    }
    const panel = dropdown.current;
    if (panel !== null && !panel.contains(document.activeElement)) {
      panel.querySelector<HTMLElement>(FOCUSABLE)?.focus();
    }
    const closeOutside = (event: MouseEvent) => {
      if (event.target instanceof Node && container.current?.contains(event.target) !== true) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', closeOutside);
    return () => {
      document.removeEventListener('mousedown', closeOutside);
    };
  }, [open, desktop]);

  function handleKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    if (event.key === 'Escape' && open) {
      close();
    }
  }

  return (
    <div ref={container} onKeyDown={handleKeyDown} className="relative">
      <button
        ref={button}
        type="button"
        aria-label={triggerLabel}
        aria-haspopup="true"
        aria-expanded={open}
        onClick={() => {
          setOpen((current) => !current);
        }}
        className={triggerClassName}
      >
        {trigger}
      </button>
      {open && !desktop && (
        <Sheet label={panelLabel} closeLabel={closeLabel} onClose={close}>
          {children(close)}
        </Sheet>
      )}
      {open && desktop && (
        <div
          ref={dropdown}
          className="absolute right-0 z-40 mt-1 min-w-56 rounded-lg bg-background shadow-lg"
        >
          {children(close)}
        </div>
      )}
    </div>
  );
}
