import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Text } from '@/shared/ui/atoms/Text/Text';

/** A recipe that is gone or out of reach: the API never says which (PD-136). */
export function RecipeNotFound() {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-2">
      <Text as="h1" size="2xl" weight="bold">
        {t('recipes.notFound.title')}
      </Text>
      <Text tone="muted">{t('recipes.notFound.description')}</Text>
      <Link to="/recipes" className="text-primary underline">
        {t('recipes.notFound.back')}
      </Link>
    </section>
  );
}
