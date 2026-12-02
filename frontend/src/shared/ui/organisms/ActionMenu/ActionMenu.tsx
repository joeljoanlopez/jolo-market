import { Ellipsis } from 'lucide-react';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Menu, type MenuAction } from '@/shared/ui/molecules/Menu/Menu';

import { PopupPanel } from '../PopupPanel/PopupPanel';

interface ActionMenuProps {
  triggerLabel: string;
  menuLabel: string;
  closeLabel: string;
  actions: MenuAction[];
}

/** A "⋯" button that opens a list of actions (PD-159). It closes after an action is chosen. */
export function ActionMenu({ triggerLabel, menuLabel, closeLabel, actions }: ActionMenuProps) {
  return (
    <PopupPanel
      triggerLabel={triggerLabel}
      trigger={<Icon icon={Ellipsis} />}
      triggerClassName="flex size-11 items-center justify-center rounded-full text-muted hover:bg-surface focus-visible:outline-2 focus-visible:outline-focus"
      panelLabel={menuLabel}
      closeLabel={closeLabel}
    >
      {(close) => (
        <Menu
          label={menuLabel}
          actions={actions.map((action) => ({
            label: action.label,
            onSelect: () => {
              close();
              action.onSelect();
            },
          }))}
        />
      )}
    </PopupPanel>
  );
}
