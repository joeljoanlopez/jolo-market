import { useId } from 'react';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Checkbox } from '@/shared/ui/atoms/Checkbox/Checkbox';
import { Text } from '@/shared/ui/atoms/Text/Text';

export interface ToggledList {
  id: string;
  name: string;
}

export interface ListTogglesPanelCopy {
  title: string;
  hint: string;
  none: string;
  failed: string;
}

interface ListTogglesPanelProps {
  /** The lists the owner owns or has joined, or `null` while they load. */
  lists: ToggledList[] | null;
  linkedListIds: ReadonlySet<string>;
  pending: boolean;
  failed: boolean;
  onToggle: (listId: string, linked: boolean) => void;
  copy: ListTogglesPanelCopy;
}

/** Owner only: shares it with the users of their lists, one toggle per list (PD-139, PD-183). */
export function ListTogglesPanel({
  lists,
  linkedListIds,
  pending,
  failed,
  onToggle,
  copy,
}: ListTogglesPanelProps) {
  const titleId = useId();

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-3">
      <span id={titleId}>
        <Text as="h2" size="lg" weight="bold">
          {copy.title}
        </Text>
      </span>
      <Text size="sm" tone="muted">
        {copy.hint}
      </Text>
      {lists !== null && lists.length === 0 ? <Text size="sm">{copy.none}</Text> : null}
      {lists !== null && lists.length > 0 ? (
        <ul className="flex flex-col">
          {lists.map((list) => (
            <li key={list.id}>
              <label className="flex min-h-11 cursor-pointer items-center gap-3">
                <Checkbox
                  checked={linkedListIds.has(list.id)}
                  disabled={pending}
                  onChange={(event) => {
                    onToggle(list.id, event.target.checked);
                  }}
                />
                <Text as="span">{list.name}</Text>
              </label>
            </li>
          ))}
        </ul>
      ) : null}
      {failed ? <Alert>{copy.failed}</Alert> : null}
    </section>
  );
}
