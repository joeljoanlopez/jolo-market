import { useState, type ReactNode, type SubmitEvent } from 'react';
import { Link } from 'react-router';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Input } from '@/shared/ui/atoms/Input/Input';
import { cn } from '@/shared/ui/lib/cn';

import type { NavItem } from '../navItem';

interface TopNavProps {
  label: string;
  brand: string;
  items: NavItem[];
  searchLabel: string;
  onSearch: (query: string) => void;
  /** What sits at the right end, such as the user menu. */
  end: ReactNode;
}

/** The bar at the top of a desktop window: brand, entries, product search and the user menu (PD-155). */
export function TopNav({ label, brand, items, searchLabel, onSearch, end }: TopNavProps) {
  const [query, setQuery] = useState('');

  function handleSubmit(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault();
    const trimmed = query.trim();
    if (trimmed !== '') {
      onSearch(trimmed);
    }
  }

  return (
    <header className="sticky top-0 z-30 flex items-center gap-6 bg-background px-6 py-2 shadow-sm">
      <Link to="/" className="font-sans text-lg font-bold text-foreground">
        {brand}
      </Link>
      <nav aria-label={label}>
        <ul className="flex gap-1">
          {items.map((item) => (
            <li key={item.to}>
              <Link
                to={item.to}
                aria-current={item.current ? 'page' : undefined}
                className={cn(
                  'flex min-h-11 items-center gap-2 rounded-md px-3 font-sans text-base hover:bg-surface focus-visible:outline-2 focus-visible:outline-focus',
                  item.current ? 'bg-surface font-bold text-primary' : 'text-muted',
                )}
              >
                <Icon icon={item.icon} />
                {item.label}
              </Link>
            </li>
          ))}
        </ul>
      </nav>
      <form role="search" onSubmit={handleSubmit} className="ml-auto w-full max-w-sm">
        <Input
          type="search"
          aria-label={searchLabel}
          placeholder={searchLabel}
          value={query}
          onChange={(event) => {
            setQuery(event.target.value);
          }}
          className="h-11"
        />
      </form>
      {end}
    </header>
  );
}
