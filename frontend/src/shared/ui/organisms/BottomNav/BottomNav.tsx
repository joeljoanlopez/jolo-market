import { Link } from 'react-router';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { cn } from '@/shared/ui/lib/cn';

import type { NavItem } from '../navItem';

interface BottomNavProps {
  label: string;
  items: NavItem[];
}

/** The tab bar fixed to the bottom of a phone screen (PD-155). */
export function BottomNav({ label, items }: BottomNavProps) {
  return (
    <nav
      aria-label={label}
      className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background pb-safe shadow-lg"
    >
      <ul className="flex">
        {items.map((item) => (
          <li key={item.to} className="flex-1">
            <Link
              to={item.to}
              aria-current={item.current ? 'page' : undefined}
              className={cn(
                'flex min-h-11 min-w-11 flex-col items-center justify-center gap-1 px-2 py-2 font-sans text-xs focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus',
                item.current ? 'font-bold text-primary' : 'text-muted',
              )}
            >
              <Icon icon={item.icon} />
              {item.label}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
