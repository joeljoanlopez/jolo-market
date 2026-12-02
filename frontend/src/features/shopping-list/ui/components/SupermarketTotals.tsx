import { ChevronUp } from 'lucide-react';
import { cva } from 'class-variance-authority';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { formatPrice } from '@/features/catalog/domain/format';
import { SupermarketBadge } from '@/features/catalog/ui/components/SupermarketBadge';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { cn } from '@/shared/ui/lib/cn';

import { pendingTotalCents, type SupermarketTotal } from '../../domain/shoppingList';

interface SupermarketTotalsProps {
  totals: SupermarketTotal[];
  /** Names of the unavailable products left out of the totals (PD-22). */
  excluded: string[];
  /** On a phone: a bar above the bottom navigation that expands to the breakdown (PD-156). */
  compact: boolean;
}

const barVariants = cva('h-full rounded-full', {
  variants: {
    supermarket: {
      mercadona: 'bg-mercadona',
      bonpreu: 'bg-bonpreu',
      aldi: 'bg-aldi',
      other: 'bg-muted',
    },
  },
});

function barColor(id: string): 'mercadona' | 'bonpreu' | 'aldi' | 'other' {
  return id === 'mercadona' || id === 'bonpreu' || id === 'aldi' ? id : 'other';
}

/** What is still to buy: the total and, per supermarket, its price × quantity of available, unchecked products (PD-45, PD-120). */
export function SupermarketTotals({ totals, excluded, compact }: SupermarketTotalsProps) {
  const { t } = useTranslation();
  const [expanded, setExpanded] = useState(false);
  const breakdownId = useId();
  const total = pendingTotalCents(totals);
  const showBreakdown = !compact || expanded;

  const breakdown = (
    <div id={breakdownId} className="flex flex-col gap-3">
      {totals.length === 0 ? (
        <Text size="sm" tone="muted">
          {t('lists.totals.empty')}
        </Text>
      ) : (
        <ul className="flex flex-col gap-3">
          {totals.map((row) => (
            <li key={row.supermarketId} className="flex flex-col gap-2">
              <div className="flex items-center justify-between gap-3">
                <div className="flex flex-col items-start gap-1">
                  <SupermarketBadge
                    supermarket={{ id: row.supermarketId, name: row.supermarketName }}
                  />
                  <Text as="span" size="sm" tone="muted">
                    {t('lists.totals.itemCount', { count: row.itemCount })}
                  </Text>
                </div>
                <Text as="span" size="lg" weight="bold">
                  {formatPrice(row.totalCents)}
                </Text>
              </div>
              <div aria-hidden="true" className="h-2 overflow-hidden rounded-full bg-surface">
                <div
                  className={barVariants({ supermarket: barColor(row.supermarketId) })}
                  style={{ width: `${String(share(row.totalCents, total))}%` }}
                />
              </div>
            </li>
          ))}
        </ul>
      )}
      {excluded.length === 0 ? null : (
        <Text size="sm" tone="muted">
          {t('lists.totals.excluded', { names: excluded.join(', ') })}
        </Text>
      )}
    </div>
  );

  if (!compact) {
    return (
      <section
        aria-label={t('lists.totals.title')}
        className="flex flex-col gap-3 rounded-xl bg-background p-4 shadow-md"
      >
        <Text as="h2" size="lg" weight="bold">
          {t('lists.totals.title')}
        </Text>
        <div className="flex items-baseline justify-between gap-3">
          <Text as="span" tone="muted">
            {t('lists.totals.pending')}
          </Text>
          <Text as="span" size="2xl" weight="bold">
            {formatPrice(total)}
          </Text>
        </div>
        {showBreakdown ? breakdown : null}
      </section>
    );
  }

  return (
    <section
      aria-label={t('lists.totals.title')}
      className="fixed inset-x-0 bottom-nav z-20 flex max-h-96 flex-col gap-3 overflow-y-auto rounded-t-xl bg-background px-4 pt-2 shadow-lg"
    >
      {expanded ? breakdown : null}
      <button
        type="button"
        aria-expanded={expanded}
        aria-controls={expanded ? breakdownId : undefined}
        onClick={() => {
          setExpanded((current) => !current);
        }}
        className="flex min-h-11 items-center justify-between gap-3 font-sans focus-visible:outline-2 focus-visible:outline-focus"
      >
        <span className="text-base text-muted">{t('lists.totals.pending')}</span>
        <span className="flex items-center gap-2 text-lg font-bold text-foreground">
          {formatPrice(total)}
          <Icon icon={ChevronUp} className={cn('transition-transform', expanded && 'rotate-180')} />
        </span>
      </button>
    </section>
  );
}

function share(cents: number, total: number): number {
  return total === 0 ? 0 : Math.round((cents / total) * 100);
}
