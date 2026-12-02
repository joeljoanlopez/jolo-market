import { Ellipsis } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Menu, type MenuAction } from '@/shared/ui/molecules/Menu/Menu';
import { Sheet } from '@/shared/ui/molecules/Sheet/Sheet';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

interface ActionMenuProps {
  triggerLabel: string;
  menuLabel: string;
  closeLabel: string;
  actions: MenuAction[];
}

/**
 * A "⋯" button that opens its actions in a bottom sheet below `md` and in a dropdown from `md`
 * up (PD-159). It closes with Escape, after an action and outside, and gives the focus back.
 */
export function ActionMenu({ triggerLabel, menuLabel, closeLabel, actions }: ActionMenuProps) {
  const desktop = useIsDesktop();
  const [open, setOpen] = useState(false);
  const container = useRef<HTMLDivElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);

  function close() {
    setOpen(false);
    trigger.current?.focus();
  }

  useEffect(() => {
    if (!open || !desktop) {
      return undefined;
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

  const choose = actions.map((action) => ({
    label: action.label,
    onSelect: () => {
      close();
      action.onSelect();
    },
  }));

  return (
    <div ref={container} onKeyDown={handleKeyDown} className="relative">
      <button
        ref={trigger}
        type="button"
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => {
          setOpen((current) => !current);
        }}
        className="flex size-11 items-center justify-center rounded-full text-muted hover:bg-surface focus-visible:outline-2 focus-visible:outline-focus"
      >
        <Icon icon={Ellipsis} label={triggerLabel} />
      </button>
      {open && !desktop && (
        <Sheet label={menuLabel} closeLabel={closeLabel} onClose={close}>
          <Menu label={menuLabel} actions={choose} />
        </Sheet>
      )}
      {open && desktop && (
        <div className="absolute right-0 z-40 mt-1 min-w-48 rounded-lg bg-background shadow-lg">
          <Menu label={menuLabel} actions={choose} />
        </div>
      )}
    </div>
  );
}
