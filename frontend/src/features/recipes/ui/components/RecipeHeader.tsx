import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { FormField } from '@/shared/ui/molecules/FormField/FormField';

import { MAX_RECIPE_NAME_LENGTH } from '../../domain/recipe';

interface RecipeHeaderProps {
  name: string;
  ownerUsername: string;
  /** Where the breadcrumb goes back to: the recipe book, keeping its chosen list (PD-178). */
  bookHref: string;
  renaming: boolean;
  /** Spanish copy of the last rename error, if any. */
  renameError: string | null;
  /** `onDone` runs once the new name is saved, to close the form. */
  onRename: (name: string, onDone: () => void) => void;
  /** The "⋯" button of the side panel on a phone, hidden while renaming (PD-219, PD-222). */
  options: ReactNode;
}

/** The top of a recipe: breadcrumb, name with its inline rename form (PD-176) and owner. */
export function RecipeHeader({
  name,
  ownerUsername,
  bookHref,
  renaming,
  renameError,
  onRename,
  options,
}: RecipeHeaderProps) {
  const { t } = useTranslation();
  // The draft lives only while the form is open, so polling never overwrites what is typed.
  const [draft, setDraft] = useState<string | null>(null);

  return (
    <header className="flex flex-col gap-3">
      <nav aria-label={t('recipes.page.breadcrumb')}>
        <ol className="flex items-center gap-2 text-sm text-muted">
          <li>
            <Link to={bookHref} className="underline-offset-2 hover:underline">
              {t('recipes.book.title')}
            </Link>
          </li>
          <li aria-hidden="true">/</li>
          <li aria-current="page">{name}</li>
        </ol>
      </nav>
      {draft === null ? (
        <div className="flex items-start justify-between gap-3">
          <div className="flex min-w-0 flex-col gap-1">
            <Text as="h1" size="2xl" weight="bold">
              {name}
            </Text>
            <Text tone="muted">{t('recipes.page.ownedBy', { username: ownerUsername })}</Text>
          </div>
          <div className="flex items-center gap-2">
            <Button
              variant="secondary"
              className="h-11"
              onClick={() => {
                setDraft(name);
              }}
            >
              {t('recipes.rename.open')}
            </Button>
            {options}
          </div>
        </div>
      ) : (
        <form
          className="flex flex-col gap-3 sm:flex-row sm:items-end"
          onSubmit={(event) => {
            event.preventDefault();
            onRename(draft, () => {
              setDraft(null);
            });
          }}
        >
          <div className="flex-1">
            <FormField
              label={t('recipes.rename.name')}
              name="name"
              value={draft}
              maxLength={MAX_RECIPE_NAME_LENGTH}
              autoComplete="off"
              // The form only exists after the user asked for it (PD-176).
              autoFocus
              {...(renameError === null ? {} : { error: renameError })}
              onChange={(event) => {
                setDraft(event.target.value);
              }}
            />
          </div>
          <div className="flex gap-2">
            <Button type="submit" disabled={renaming} className="h-11">
              {t('recipes.rename.save')}
            </Button>
            <Button
              variant="secondary"
              className="h-11"
              onClick={() => {
                setDraft(null);
              }}
            >
              {t('recipes.rename.cancel')}
            </Button>
          </div>
        </form>
      )}
    </header>
  );
}
