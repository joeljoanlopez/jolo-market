import { ChevronDown } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { cn } from '@/shared/ui/lib/cn';

interface PurchasedGroupProps {
  count: number;
  /** The checked rows, shown while the group is expanded. */
  children: ReactNode;
}

/** The checked items of a list, folded at the end and collapsed by default (PD-167). */
export function PurchasedGroup({ count, children }: PurchasedGroupProps) {
  const { t } = useTranslation();
  const [expanded, setExpanded] = useState(false);
  const rowsId = useId();

  return (
    <div className="flex flex-col gap-2">
      <button
        type="button"
        aria-expanded={expanded}
        aria-controls={expanded ? rowsId : undefined}
        onClick={() => {
          setExpanded((current) => !current);
        }}
        className="flex min-h-11 items-center justify-between gap-2 font-sans text-sm font-bold text-muted focus-visible:outline-2 focus-visible:outline-focus"
      >
        {t('lists.page.purchased', { count })}
        <Icon icon={ChevronDown} className={cn('transition-transform', expanded && 'rotate-180')} />
      </button>
      {expanded ? (
        <ul id={rowsId} className="flex flex-col">
          {children}
        </ul>
      ) : null}
    </div>
  );
}
