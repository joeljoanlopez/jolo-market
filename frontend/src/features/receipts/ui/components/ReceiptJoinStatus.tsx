import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

type ReceiptJoinStatusProps =
  { status: 'joining' } | { status: 'invalid' } | { status: 'error'; onRetry: () => void };

/** What `/receipts/join/:token` shows until it opens the receipt. */
export function ReceiptJoinStatus(props: ReceiptJoinStatusProps) {
  const { t } = useTranslation();

  switch (props.status) {
    case 'joining':
      return (
        <div role="status">
          <Text tone="muted">{t('receipts.join.joining')}</Text>
        </div>
      );
    case 'invalid':
      return (
        <section className="flex flex-col gap-2">
          <Text as="h1" size="2xl" weight="bold">
            {t('receipts.join.invalidTitle')}
          </Text>
          <Text tone="muted">{t('receipts.join.invalid')}</Text>
          <Link to="/receipts" className="text-primary underline">
            {t('receipts.join.back')}
          </Link>
        </section>
      );
    case 'error':
      return (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('receipts.join.failed')}</Text>
          <Button variant="secondary" onClick={props.onRetry}>
            {t('receipts.join.retry')}
          </Button>
        </div>
      );
  }
}
