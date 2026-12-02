import { Ellipsis } from 'lucide-react';
import type { TFunction } from 'i18next';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Menu, type MenuAction } from '@/shared/ui/molecules/Menu/Menu';
import { PopupPanel } from '@/shared/ui/organisms/PopupPanel/PopupPanel';

import { SECTIONS, type SectionId } from '../../domain/sections';
import type { ListItem } from '../../domain/shoppingList';

interface ListItemMenuProps {
  item: ListItem;
  name: string;
  /** Opens the product page; `null` when the item has no known product. */
  onViewProduct: (() => void) | null;
  onRemove: () => void;
  /** A section id chosen by hand, or `null` to follow the catalog ("Otros" for free text, PD-92). */
  onSectionChange: (section: SectionId | null) => void;
}

/** The "⋯" menu of a row: a sheet below `md`, a dropdown from `md` up (PD-159). */
export function ListItemMenu({
  item,
  name,
  onViewProduct,
  onRemove,
  onSectionChange,
}: ListItemMenuProps) {
  const { t } = useTranslation();

  return (
    <PopupPanel
      triggerLabel={t('lists.item.menu', { name })}
      trigger={<Icon icon={Ellipsis} />}
      triggerClassName="flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface focus-visible:outline-2 focus-visible:outline-focus"
      panelLabel={t('lists.item.menuLabel')}
      closeLabel={t('lists.item.menuClose')}
    >
      {(close) => (
        <ItemMenuContent
          item={item}
          onViewProduct={onViewProduct}
          onRemove={onRemove}
          onSectionChange={onSectionChange}
          close={close}
        />
      )}
    </PopupPanel>
  );
}

/** The value of the "Automática" choice of a product item. */
const AUTOMATIC = 'automatic';

type View = 'actions' | 'sections';

function ItemMenuContent({
  item,
  onViewProduct,
  onRemove,
  onSectionChange,
  close,
}: Omit<ListItemMenuProps, 'name'> & { close: () => void }) {
  const { t } = useTranslation();
  const [view, setView] = useState<View>('actions');

  if (view === 'sections') {
    return (
      <Menu
        label={t('lists.item.sectionMenuLabel')}
        actions={[
          ...sectionChoices(item, t).map((choice) => ({
            label: choice.label,
            selected: choice.selected,
            onSelect: () => {
              close();
              onSectionChange(
                choice.value === AUTOMATIC || (item.type === 'text' && choice.value === 'other')
                  ? null
                  : choice.value,
              );
            },
          })),
          {
            label: t('lists.item.back'),
            onSelect: () => {
              setView('actions');
            },
          },
        ]}
      />
    );
  }

  const actions: MenuAction[] = [
    ...(item.checked
      ? []
      : [
          {
            label: t('lists.item.changeSection'),
            onSelect: () => {
              setView('sections');
            },
          },
        ]),
    ...(onViewProduct === null
      ? []
      : [
          {
            label: t('lists.item.viewProduct'),
            onSelect: () => {
              close();
              onViewProduct();
            },
          },
        ]),
    {
      label: t('lists.item.removeFromList'),
      onSelect: () => {
        close();
        onRemove();
      },
    },
  ];
  return <Menu label={t('lists.item.menuLabel')} actions={actions} />;
}

interface SectionChoice {
  value: SectionId | typeof AUTOMATIC;
  label: string;
  selected: boolean;
}

/**
 * The sections a pending item can go to (PD-92). A product can follow its catalog section
 * ("Automática"); a free-text item without a choice is in "Otros", so choosing "Otros" removes it.
 */
function sectionChoices(item: ListItem, t: TFunction): SectionChoice[] {
  const choices: SectionChoice[] = SECTIONS.map((section) => ({
    value: section,
    label: t(`lists.sections.${section}`),
    selected: (item.sectionOverride ?? (item.type === 'product' ? null : 'other')) === section,
  }));
  if (item.type !== 'product') {
    return choices;
  }
  return [
    {
      value: AUTOMATIC,
      label: t('lists.item.automaticSection', {
        section: t(`lists.sections.${item.product.section}`),
      }),
      selected: item.sectionOverride === null,
    },
    ...choices,
  ];
}
