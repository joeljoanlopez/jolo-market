import { Ellipsis } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Sheet } from '@/shared/ui/molecules/Sheet/Sheet';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

interface OptionsSheetProps {
  /** The accessible name of the "⋯" button and the title of the sheet. */
  label: string;
  closeLabel: string;
  /** Receives `close`, for the actions that leave the page (PD-220). */
  children: (close: () => void) => ReactNode;
}

/**
 * On a phone, a "⋯" button in a page header that opens the page's side panel in a bottom sheet
 * (PD-219). It stays open after the actions that stay on the page (PD-220). From `md` up the
 * page shows the panel itself, so this renders nothing.
 */
export function OptionsSheet({ label, closeLabel, children }: OptionsSheetProps) {
  const desktop = useIsDesktop();
  const [open, setOpen] = useState(false);
  const button = useRef<HTMLButtonElement>(null);
  // Counts the closings that give the focus back, so the effect runs after the sheet is gone.
  const [focusReturns, setFocusReturns] = useState(0);

  useEffect(() => {
    if (focusReturns > 0) {
      button.current?.focus();
    }
  }, [focusReturns]);

  if (desktop) {
    return null;
  }

  function dismiss() {
    setOpen(false);
    setFocusReturns((count) => count + 1);
  }

  function leave() {
    setOpen(false);
  }

  return (
    <>
      <button
        ref={button}
        type="button"
        aria-label={label}
        aria-haspopup="dialog"
        aria-expanded={open}
        onClick={() => {
          setOpen(true);
        }}
        className="flex size-11 shrink-0 items-center justify-center rounded-full bg-surface text-foreground hover:bg-border focus-visible:outline-2 focus-visible:outline-focus"
      >
        <Icon icon={Ellipsis} />
      </button>
      {open ? (
        <Sheet label={label} title={label} closeLabel={closeLabel} onClose={dismiss}>
          <div className="flex flex-col gap-6 px-4 pt-2">{children(leave)}</div>
        </Sheet>
      ) : null}
    </>
  );
}
