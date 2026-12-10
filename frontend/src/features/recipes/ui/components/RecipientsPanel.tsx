import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { RecipeUser } from '../../domain/recipe';

interface RecipientsPanelProps {
  recipients: RecipeUser[];
  pending: boolean;
  onRemoveRecipient: (userId: string) => void;
  onRegenerateLink: () => void;
}

/** Owner only: who follows the recipe by link, removing them, and a new link (asked first, PD-137). */
export function RecipientsPanel({
  recipients,
  pending,
  onRemoveRecipient,
  onRegenerateLink,
}: RecipientsPanelProps) {
  const { t } = useTranslation();
  const titleId = useId();
  const [confirming, setConfirming] = useState(false);

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-3">
      <span id={titleId}>
        <Text as="h2" size="lg" weight="bold">
          {t('recipes.recipients.title')}
        </Text>
      </span>
      {recipients.length === 0 ? (
        <Text size="sm">{t('recipes.recipients.none')}</Text>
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
                {t('recipes.recipients.remove', { username: recipient.username })}
              </Button>
            </li>
          ))}
        </ul>
      )}
      {confirming ? (
        <div className="flex flex-col gap-2">
          <Text size="sm">{t('recipes.recipients.confirmRegenerate')}</Text>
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
              {t('recipes.recipients.confirm')}
            </Button>
            <Button
              variant="secondary"
              size="sm"
              onClick={() => {
                setConfirming(false);
              }}
            >
              {t('recipes.recipients.cancel')}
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
            {t('recipes.recipients.regenerate')}
          </Button>
        </div>
      )}
    </section>
  );
}
