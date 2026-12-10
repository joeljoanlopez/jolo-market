import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';

type RecipeJoinStatusProps =
  { status: 'joining' } | { status: 'invalid' } | { status: 'error'; onRetry: () => void };

/** What `/recipes/join/:token` shows until it opens the recipe. */
export function RecipeJoinStatus(props: RecipeJoinStatusProps) {
  const { t } = useTranslation();

  switch (props.status) {
    case 'joining':
      return (
        <div role="status">
          <Text tone="muted">{t('recipes.join.joining')}</Text>
        </div>
      );
    case 'invalid':
      return (
        <section className="flex flex-col gap-2">
          <Text as="h1" size="2xl" weight="bold">
            {t('recipes.join.invalidTitle')}
          </Text>
          <Text tone="muted">{t('recipes.join.invalid')}</Text>
          <Link to="/recipes" className="text-primary underline">
            {t('recipes.join.back')}
          </Link>
        </section>
      );
    case 'error':
      return (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('recipes.join.failed')}</Text>
          <Button variant="secondary" onClick={props.onRetry}>
            {t('recipes.join.retry')}
          </Button>
        </div>
      );
  }
}
