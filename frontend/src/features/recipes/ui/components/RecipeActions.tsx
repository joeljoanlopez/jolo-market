import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

import type { RecipeRole } from '../../domain/recipe';

interface RecipeActionsProps {
  recipeName: string;
  role: RecipeRole;
  pending: boolean;
  onDuplicate: () => void;
  onDelete: () => void;
  onLeave: () => void;
}

/**
 * Everyone duplicates (PD-171); the owner deletes, asked first (PD-42); a recipient by link stops
 * following, which a member who reaches it only through a list cannot do (PD-137, PD-139).
 */
export function RecipeActions({
  recipeName,
  role,
  pending,
  onDuplicate,
  onDelete,
  onLeave,
}: RecipeActionsProps) {
  const { t } = useTranslation();
  const [confirming, setConfirming] = useState(false);

  if (confirming) {
    return (
      <div className="flex flex-col gap-2">
        <Text>{t('recipes.actions.confirmDelete', { name: recipeName })}</Text>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="danger"
            disabled={pending}
            onClick={() => {
              onDelete();
              setConfirming(false);
            }}
          >
            {t('recipes.actions.confirm')}
          </Button>
          <Button
            variant="secondary"
            onClick={() => {
              setConfirming(false);
            }}
          >
            {t('recipes.actions.cancel')}
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="flex flex-wrap gap-2">
      <Button variant="secondary" disabled={pending} onClick={onDuplicate}>
        {t('recipes.actions.duplicate')}
      </Button>
      {role === 'recipient' ? (
        <Button variant="secondary" disabled={pending} onClick={onLeave}>
          {t('recipes.actions.leave')}
        </Button>
      ) : null}
      {role === 'owner' ? (
        <Button
          variant="danger"
          disabled={pending}
          onClick={() => {
            setConfirming(true);
          }}
        >
          {t('recipes.actions.delete')}
        </Button>
      ) : null}
    </div>
  );
}
