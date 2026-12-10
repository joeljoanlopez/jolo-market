import { useTranslation } from 'react-i18next';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { FormField } from '@/shared/ui/molecules/FormField/FormField';

import { MAX_RECIPE_NAME_LENGTH } from '../../domain/recipe';

interface CreateRecipeFormProps {
  name: string;
  /** Spanish copy of the last error, if any. */
  error: string | null;
  pending: boolean;
  onNameChange: (name: string) => void;
  onSubmit: () => void;
  /** Closes the form without creating anything (PD-181). */
  onCancel: () => void;
}

export function CreateRecipeForm({
  name,
  error,
  pending,
  onNameChange,
  onSubmit,
  onCancel,
}: CreateRecipeFormProps) {
  const { t } = useTranslation();

  return (
    <form
      className="flex flex-col gap-3 sm:flex-row sm:items-end"
      onSubmit={(event) => {
        event.preventDefault();
        onSubmit();
      }}
    >
      <div className="flex-1">
        <FormField
          label={t('recipes.create.name')}
          name="name"
          value={name}
          maxLength={MAX_RECIPE_NAME_LENGTH}
          autoComplete="off"
          // The form only exists after the user asked for it, so moving focus here is expected (PD-181).
          autoFocus
          {...(error === null ? {} : { error })}
          onChange={(event) => {
            onNameChange(event.target.value);
          }}
        />
      </div>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending} className="h-11">
          {t('recipes.create.submit')}
        </Button>
        <Button variant="secondary" className="h-11" onClick={onCancel}>
          {t('recipes.create.cancel')}
        </Button>
      </div>
    </form>
  );
}
