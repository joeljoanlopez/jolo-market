import { useTranslation } from 'react-i18next';

import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

interface AddToRecipeButtonProps {
  productName: string;
  recipeName: string;
  pending: boolean;
  added: boolean;
  failed: boolean;
  onAdd: () => void;
}

/** "Añadir a la receta" of a search result opened from a recipe (PD-203). */
export function AddToRecipeButton({
  productName,
  recipeName,
  pending,
  added,
  failed,
  onAdd,
}: AddToRecipeButtonProps) {
  const { t } = useTranslation();

  return (
    <div className="flex flex-col items-start gap-2">
      <Button
        variant="secondary"
        size="sm"
        className="h-11"
        aria-label={t('recipes.search.addLabel', { name: productName, recipe: recipeName })}
        disabled={pending}
        onClick={onAdd}
      >
        {t('recipes.search.add')}
      </Button>
      {failed ? <Alert>{t('recipes.search.failed')}</Alert> : null}
      <div role="status">
        {added ? (
          <Text size="sm" weight="medium">
            {t('recipes.search.added', { name: recipeName })}
          </Text>
        ) : null}
      </div>
    </div>
  );
}
