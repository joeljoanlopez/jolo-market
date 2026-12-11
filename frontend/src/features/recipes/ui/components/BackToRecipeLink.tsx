import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

/** Back to the recipe a search was opened from (PD-203). */
export function BackToRecipeLink({ href, recipeName }: { href: string; recipeName: string }) {
  const { t } = useTranslation();

  return (
    <Link to={href} className="self-start text-primary underline underline-offset-2">
      {t('recipes.search.back', { name: recipeName })}
    </Link>
  );
}
