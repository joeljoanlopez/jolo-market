import { useTranslation } from 'react-i18next';

import { Button } from '@/shared/ui/atoms/Button/Button';

import type { Supermarket } from '../../domain/product';

interface SupermarketFilterProps {
  supermarkets: Supermarket[];
  /** Slug of the chosen supermarket; undefined means every supermarket. */
  value: string | undefined;
  onChange: (supermarket: string | undefined) => void;
}

/**
 * "Todos" and one chip per supermarket; the chosen one is pressed (PD-33). Below `md` the chips
 * are a row that scrolls on its own; from `md` up they are the filters column (PD-156, PD-158).
 */
export function SupermarketFilter({ supermarkets, value, onChange }: SupermarketFilterProps) {
  const { t } = useTranslation();
  const options = [{ id: undefined, name: t('catalog.search.allSupermarkets') }, ...supermarkets];

  return (
    <div
      role="group"
      aria-label={t('catalog.search.supermarket')}
      className="flex gap-2 overflow-x-auto pb-1 md:flex-col md:items-stretch md:overflow-visible"
    >
      {options.map((option) => (
        <Button
          key={option.id ?? 'all'}
          variant={option.id === value ? 'primary' : 'secondary'}
          aria-pressed={option.id === value}
          className="h-11 shrink-0 md:justify-start"
          onClick={() => {
            onChange(option.id);
          }}
        >
          {option.name}
        </Button>
      ))}
    </div>
  );
}
