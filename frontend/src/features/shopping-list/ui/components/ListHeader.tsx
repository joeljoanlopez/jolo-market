import { Share2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';

import { ListProgress } from './ListProgress';

interface ListHeaderProps {
  name: string;
  ownerUsername: string;
  checked: number;
  total: number;
  /** Only the owner on a phone has the share icon; it copies the link (PD-168). */
  share: { copied: boolean; onCopy: () => void } | null;
  /** The "⋯" button that opens the side panel on a phone (PD-219). */
  options: ReactNode;
}

/**
 * The top of an open list: breadcrumb, name, owner, progress and, on a phone, the share icon
 * (PD-156) and the "⋯" button of the side panel (PD-219).
 */
export function ListHeader({
  name,
  ownerUsername,
  checked,
  total,
  share,
  options,
}: ListHeaderProps) {
  const { t } = useTranslation();

  return (
    <header className="flex flex-col gap-3">
      <nav aria-label={t('lists.page.breadcrumb')}>
        <ol className="flex items-center gap-2 text-sm text-muted">
          <li>
            <Link to="/" className="underline-offset-2 hover:underline">
              {t('lists.page.breadcrumbLists')}
            </Link>
          </li>
          <li aria-hidden="true">/</li>
          <li aria-current="page">{name}</li>
        </ol>
      </nav>
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 flex-col gap-1">
          <Text as="h1" size="2xl" weight="bold">
            {name}
          </Text>
          <Text tone="muted">{t('lists.page.ownedBy', { username: ownerUsername })}</Text>
        </div>
        <div className="flex items-center gap-2">
          {share === null ? null : (
            <>
              <span role="status">
                {share.copied ? (
                  <Text as="span" size="sm" weight="medium">
                    {t('lists.share.copied')}
                  </Text>
                ) : null}
              </span>
              <button
                type="button"
                aria-label={t('lists.page.share')}
                onClick={share.onCopy}
                className="flex size-11 items-center justify-center rounded-full bg-surface text-foreground hover:bg-border focus-visible:outline-2 focus-visible:outline-focus"
              >
                <Icon icon={Share2} />
              </button>
            </>
          )}
          {options}
        </div>
      </div>
      <ListProgress listName={name} checked={checked} total={total} />
    </header>
  );
}
