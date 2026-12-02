import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

import type { SectionId } from '../../domain/sections';

/** The header of a group of pending items: the section name and how many items it holds (PD-93). */
export function SectionHeader({ section, count }: { section: SectionId; count: number }) {
  const { t } = useTranslation();
  return (
    <div className="flex items-center justify-between gap-2">
      <Text as="h2" size="sm" weight="bold" tone="muted">
        {t(`lists.sections.${section}`)}
      </Text>
      <Text as="span" size="sm" tone="muted">
        {count}
      </Text>
    </div>
  );
}
