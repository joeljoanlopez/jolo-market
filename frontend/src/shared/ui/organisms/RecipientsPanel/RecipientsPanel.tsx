import { useId, useState } from 'react';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

export interface Recipient {
  id: string;
  username: string;
}

export interface RecipientsPanelCopy {
  title: string;
  none: string;
  remove: (username: string) => string;
  regenerate: string;
  confirmRegenerate: string;
  confirm: string;
  cancel: string;
}

interface RecipientsPanelProps {
  recipients: Recipient[];
  pending: boolean;
  onRemoveRecipient: (userId: string) => void;
  onRegenerateLink: () => void;
  copy: RecipientsPanelCopy;
}

/** Owner only: who follows it by link, removing them, and a new link (asked first, PD-137). */
export function RecipientsPanel({
  recipients,
  pending,
  onRemoveRecipient,
  onRegenerateLink,
  copy,
}: RecipientsPanelProps) {
  const titleId = useId();
  const [confirming, setConfirming] = useState(false);

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-3">
      <span id={titleId}>
        <Text as="h2" size="lg" weight="bold">
          {copy.title}
        </Text>
      </span>
      {recipients.length === 0 ? (
        <Text size="sm">{copy.none}</Text>
      ) : (
        <ul className="flex flex-col gap-2">
          {recipients.map((recipient) => (
            <li key={recipient.id} className="flex items-center justify-between gap-3">
              <Text as="span">{recipient.username}</Text>
              <Button
                variant="secondary"
                size="sm"
                disabled={pending}
                onClick={() => {
                  onRemoveRecipient(recipient.id);
                }}
              >
                {copy.remove(recipient.username)}
              </Button>
            </li>
          ))}
        </ul>
      )}
      {confirming ? (
        <div className="flex flex-col gap-2">
          <Text size="sm">{copy.confirmRegenerate}</Text>
          <div className="flex flex-wrap gap-2">
            <Button
              variant="danger"
              size="sm"
              disabled={pending}
              onClick={() => {
                onRegenerateLink();
                setConfirming(false);
              }}
            >
              {copy.confirm}
            </Button>
            <Button
              variant="secondary"
              size="sm"
              onClick={() => {
                setConfirming(false);
              }}
            >
              {copy.cancel}
            </Button>
          </div>
        </div>
      ) : (
        <div>
          <Button
            variant="secondary"
            size="sm"
            disabled={pending}
            onClick={() => {
              setConfirming(true);
            }}
          >
            {copy.regenerate}
          </Button>
        </div>
      )}
    </section>
  );
}
