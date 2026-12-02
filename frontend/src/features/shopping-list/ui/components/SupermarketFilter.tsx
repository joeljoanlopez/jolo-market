import { cva } from 'class-variance-authority';
import { useTranslation } from 'react-i18next';

import { formatPrice } from '@/features/catalog/domain/format';
import { Button } from '@/shared/ui/atoms/Button/Button';

import type { SupermarketChip } from '../../domain/supermarketFilter';

interface SupermarketFilterProps {
  chips: SupermarketChip[];
  /** The chosen supermarket; `null` is "Todos". */
  selected: string | null;
  onSelect: (supermarketId: string | null) => void;
}

const dotVariants = cva('size-3 shrink-0 rounded-full', {
  variants: {
    supermarket: {
      mercadona: 'bg-mercadona',
      bonpreu: 'bg-bonpreu',
      aldi: 'bg-aldi',
      other: 'bg-muted',
    },
  },
});

// Supermarkets with their own theme colors (PD-20); any other one gets a neutral dot.
function dotColor(id: string): 'mercadona' | 'bonpreu' | 'aldi' | 'other' {
  return id === 'mercadona' || id === 'bonpreu' || id === 'aldi' ? id : 'other';
}

/**
 * "Todos", then one chip per supermarket with its color, name and estimated total; the chosen one
 * is pressed (PD-84). Below `md` the chips scroll on their own instead of wrapping (PD-158).
 */
export function SupermarketFilter({ chips, selected, onSelect }: SupermarketFilterProps) {
  const { t } = useTranslation();

  return (
    <div
      role="group"
      aria-label={t('lists.filter.label')}
      className="flex gap-2 overflow-x-auto pb-1 md:flex-wrap"
    >
      <Button
        className="h-11 shrink-0"
        variant={selected === null ? 'primary' : 'secondary'}
        aria-pressed={selected === null}
        onClick={() => {
          onSelect(null);
        }}
      >
        {t('lists.filter.all')}
      </Button>
      {chips.map((chip) => (
        <Button
          key={chip.supermarketId}
          variant={chip.supermarketId === selected ? 'primary' : 'secondary'}
          aria-pressed={chip.supermarketId === selected}
          className="h-11 shrink-0 gap-2"
          onClick={() => {
            onSelect(chip.supermarketId);
          }}
        >
          <span
            aria-hidden="true"
            className={dotVariants({ supermarket: dotColor(chip.supermarketId) })}
          />
          <span>{chip.supermarketName}</span>
          <span>{formatPrice(chip.totalCents)}</span>
        </Button>
      ))}
    </div>
  );
}
