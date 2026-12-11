import { X } from 'lucide-react';
import { useEffect, useRef, type KeyboardEvent, type ReactNode } from 'react';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';

interface SheetProps {
  label: string;
  /** A visible heading next to the close button. */
  title?: string;
  closeLabel: string;
  onClose: () => void;
  children: ReactNode;
}

const FOCUSABLE = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';

/** A modal panel anchored to the bottom of the screen, for the phone (PD-159). */
export function Sheet({ label, title, closeLabel, onClose, children }: SheetProps) {
  const dialog = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const element = dialog.current;
    if (element !== null && !element.contains(document.activeElement)) {
      element.querySelector<HTMLElement>(FOCUSABLE)?.focus();
    }
  }, []);

  // Escape also closes it when the focus fell out of it, as when the focused control is disabled
  // while an action is saved; inside, `handleKeyDown` already handles it.
  useEffect(() => {
    const closeOnEscape = (event: globalThis.KeyboardEvent) => {
      if (
        event.key === 'Escape' &&
        !(event.target instanceof Node && dialog.current?.contains(event.target) === true)
      ) {
        onClose();
      }
    };
    document.addEventListener('keydown', closeOnEscape);
    return () => {
      document.removeEventListener('keydown', closeOnEscape);
    };
  }, [onClose]);

  function handleKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    if (event.key === 'Escape') {
      event.stopPropagation();
      onClose();
      return;
    }
    if (event.key !== 'Tab' || dialog.current === null) {
      return;
    }
    const focusable = Array.from(dialog.current.querySelectorAll<HTMLElement>(FOCUSABLE));
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first?.focus();
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-end">
      <div
        data-testid="sheet-backdrop"
        onClick={onClose}
        className="absolute inset-0 bg-foreground/40"
      />
      <div
        ref={dialog}
        role="dialog"
        aria-modal="true"
        aria-label={label}
        onKeyDown={handleKeyDown}
        // A long panel scrolls inside the sheet instead of leaving the screen.
        className="relative max-h-full w-full overflow-y-auto rounded-t-xl bg-background pb-4 shadow-lg"
      >
        <div className="flex items-center justify-between gap-3 pt-2 pr-2 pl-4">
          {title === undefined ? (
            <span />
          ) : (
            <Text as="h2" size="lg" weight="bold">
              {title}
            </Text>
          )}
          <button
            type="button"
            onClick={onClose}
            className="flex size-11 items-center justify-center rounded-full text-muted hover:bg-surface focus-visible:outline-2 focus-visible:outline-focus"
          >
            <Icon icon={X} label={closeLabel} />
          </button>
        </div>
        {children}
      </div>
    </div>
  );
}
