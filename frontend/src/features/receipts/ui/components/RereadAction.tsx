import { useState } from 'react';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

export interface RereadActionCopy {
  action: string;
  confirmText: string;
  cancel: string;
}

interface RereadActionProps {
  pending: boolean;
  onReread: () => void;
  copy: RereadActionCopy;
}

/** "Volver a leer", asked first, since the draft is replaced by what is read (PD-239). */
export function RereadAction({ pending, onReread, copy }: RereadActionProps) {
  const [confirming, setConfirming] = useState(false);

  if (!confirming) {
    return (
      <Button
        variant="secondary"
        disabled={pending}
        onClick={() => {
          setConfirming(true);
        }}
      >
        {copy.action}
      </Button>
    );
  }

  return (
    <div className="flex basis-full flex-col gap-2">
      <Text>{copy.confirmText}</Text>
      <div className="flex flex-wrap gap-2">
        <Button
          disabled={pending}
          onClick={() => {
            onReread();
            setConfirming(false);
          }}
        >
          {copy.action}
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
