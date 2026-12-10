import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Text } from '@/shared/ui/atoms/Text/Text';

/** A receipt that is gone or out of reach: the API never says which (PD-15, PD-182). */
export function ReceiptNotFound() {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-2">
      <Text as="h1" size="2xl" weight="bold">
        {t('receipts.notFound.title')}
      </Text>
      <Text tone="muted">{t('receipts.notFound.description')}</Text>
      <Link to="/receipts" className="text-primary underline">
        {t('receipts.notFound.back')}
      </Link>
    </section>
  );
}
