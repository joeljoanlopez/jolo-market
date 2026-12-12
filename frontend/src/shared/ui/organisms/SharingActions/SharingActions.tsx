import { useState, type ReactNode } from 'react';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

export interface SharingActionsCopy {
  duplicate: string;
  leave: string;
  delete: string;
  confirmDelete: string;
  confirm: string;
  cancel: string;
}

interface SharingActionsProps {
  /** Only the owner deletes (PD-42, PD-184). */
  canDelete: boolean;
  /** Only a recipient by link stops following (PD-137, PD-183). */
  canLeave: boolean;
  pending: boolean;
  /** When it cannot be duplicated right now, such as a receipt still being read (PD-186). */
  duplicateDisabled?: boolean;
  /** Another action shown right after "Duplicar", such as reading a receipt again (PD-239). */
  afterDuplicate?: ReactNode;
  onDuplicate: () => void;
  onDelete: () => void;
  onLeave: () => void;
  copy: SharingActionsCopy;
}

/**
 * Everyone duplicates (PD-171, PD-186); the owner deletes, asked first (PD-42); a recipient by
 * link stops following, which a member who reaches it only through a list cannot do (PD-137,
 * PD-139, PD-183).
 */
export function SharingActions({
  canDelete,
  canLeave,
  pending,
  duplicateDisabled = false,
  afterDuplicate = null,
  onDuplicate,
  onDelete,
  onLeave,
  copy,
}: SharingActionsProps) {
  const [confirming, setConfirming] = useState(false);

  if (confirming) {
    return (
      <div className="flex flex-col gap-2">
        <Text>{copy.confirmDelete}</Text>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="danger"
            disabled={pending}
            onClick={() => {
              onDelete();
              setConfirming(false);
            }}
          >
            {copy.confirm}
          </Button>
          <Button
            variant="secondary"
            onClick={() => {
              setConfirming(false);
            }}
          >
            {copy.cancel}
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="flex flex-wrap gap-2">
      <Button variant="secondary" disabled={pending || duplicateDisabled} onClick={onDuplicate}>
        {copy.duplicate}
      </Button>
      {afterDuplicate}
      {canLeave ? (
        <Button variant="secondary" disabled={pending} onClick={onLeave}>
          {copy.leave}
        </Button>
      ) : null}
      {canDelete ? (
        <Button
          variant="danger"
          disabled={pending}
          onClick={() => {
            setConfirming(true);
          }}
        >
          {copy.delete}
        </Button>
      ) : null}
    </div>
  );
}
