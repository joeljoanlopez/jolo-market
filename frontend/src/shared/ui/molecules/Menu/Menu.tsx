import { useEffect, useRef, type KeyboardEvent } from 'react';

import { Check } from 'lucide-react';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { cn } from '@/shared/ui/lib/cn';

export interface MenuAction {
  label: string;
  onSelect: () => void;
  /** Set it on every action of a choice among several: the chosen one is checked. */
  selected?: boolean;
}

interface MenuProps {
  label: string;
  actions: MenuAction[];
  className?: string;
}

/** A list of actions reachable with the arrow keys. The first one is focused when it appears. */
export function Menu({ label, actions, className }: MenuProps) {
  const list = useRef<HTMLUListElement>(null);

  useEffect(() => {
    items(list.current)[0]?.focus();
  }, []);

  function handleKeyDown(event: KeyboardEvent<HTMLUListElement>) {
    const buttons = items(list.current);
    const current = buttons.findIndex((button) => button === document.activeElement);
    const target = nextIndex(event.key, current, buttons.length);
    if (target === undefined) {
      return;
    }
    event.preventDefault();
    buttons[target]?.focus();
  }

  return (
    <ul
      ref={list}
      role="menu"
      aria-label={label}
      onKeyDown={handleKeyDown}
      className={cn('flex flex-col py-1', className)}
    >
      {actions.map((action) => (
        <li key={action.label} role="none">
          <button
            type="button"
            role={action.selected === undefined ? 'menuitem' : 'menuitemradio'}
            aria-checked={action.selected}
            onClick={action.onSelect}
            className="flex min-h-11 w-full items-center px-4 text-left font-sans text-base text-foreground hover:bg-surface focus-visible:bg-surface focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
          >
            <span className="flex-1">{action.label}</span>
            {action.selected === true ? <Icon icon={Check} /> : null}
          </button>
        </li>
      ))}
    </ul>
  );
}

function items(list: HTMLUListElement | null): HTMLElement[] {
  return list === null ? [] : Array.from(list.querySelectorAll<HTMLElement>('[role^="menuitem"]'));
}

function nextIndex(key: string, current: number, count: number): number | undefined {
  switch (key) {
    case 'ArrowDown':
      return (current + 1) % count;
    case 'ArrowUp':
      return (current - 1 + count) % count;
    case 'Home':
      return 0;
    case 'End':
      return count - 1;
    default:
      return undefined;
  }
}
