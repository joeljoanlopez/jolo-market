import { useTranslation } from 'react-i18next';

import { Text } from '@/shared/ui/atoms/Text/Text';

/** The /suggestions page: the form and "Mis sugerencias" (PD-211). */
export function SuggestionsPageContainer() {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-6">
      <Text as="h1" size="2xl" weight="bold">
        {t('suggestions.title')}
      </Text>
    </section>
  );
}
