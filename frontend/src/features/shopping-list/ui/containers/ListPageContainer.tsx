import { useEffect, useState } from 'react';
import { ChefHat, Receipt } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';

import { useSupermarkets } from '@/features/catalog/application/useSupermarkets';
import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Card } from '@/shared/ui/atoms/Card/Card';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { cn } from '@/shared/ui/lib/cn';
import { OptionsSheet } from '@/shared/ui/organisms/OptionsSheet/OptionsSheet';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

import { useListItems, type AddItemError } from '../../application/useListItems';
import { useListManagement, type ListAction } from '../../application/useListManagement';
import { useShoppingList } from '../../application/useShoppingList';
import { groupBySection } from '../../domain/sections';
import {
  isOwner,
  joinPath,
  unpricedItems,
  type ListItem,
  type ShoppingList,
} from '../../domain/shoppingList';
import { searchResultsPath } from '../../domain/suggestions';
import {
  hiddenWithoutSupermarket,
  isSupermarketChip,
  itemsOfSupermarket,
  supermarketChips,
} from '../../domain/supermarketFilter';
import { AddItemForm } from '../components/AddItemForm';
import { ListActions } from '../components/ListActions';
import { ListHeader } from '../components/ListHeader';
import { ListItemRow } from '../components/ListItemRow';
import { ListNotFound } from '../components/ListNotFound';
import { SectionHeader } from '../components/SectionHeader';
import { MembersPanel } from '../components/MembersPanel';
import { PurchasedGroup } from '../components/PurchasedGroup';
import { ShareLinkButton } from '../components/ShareLinkButton';
import { SupermarketFilter } from '../components/SupermarketFilter';
import { SupermarketTotals } from '../components/SupermarketTotals';
import { useAddItemForm } from './useAddItemForm';

/** `/lists/:listId`: an open list, kept up to date while it is on screen (PD-7). */
export function ListPageContainer() {
  const { t } = useTranslation();
  const { listId = '' } = useParams();
  const state = useShoppingList(listId);

  switch (state.status) {
    case 'loading':
      return (
        <div role="status">
          <Text tone="muted">{t('lists.page.loading')}</Text>
        </div>
      );
    case 'notFound':
      return <ListNotFound />;
    case 'error':
      return (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('lists.page.loadFailed')}</Text>
          <Button variant="secondary" onClick={state.retry}>
            {t('lists.page.retry')}
          </Button>
        </div>
      );
    case 'success':
      return <OpenList list={state.list} />;
  }
}

function OpenList({ list }: { list: ShoppingList }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const items = useListItems(list.id);
  const management = useListManagement(list.id);
  const supermarketNames = useSupermarketNames(list);
  const addition = useAddItemForm((text) => searchResultsPath(text, list.id));
  const filter = useSupermarketFilter(list);
  const goHome = () => {
    void navigate('/');
  };

  const addErrors: Record<AddItemError, string> = {
    invalid: t('lists.add.invalid'),
    failed: t('lists.add.failed'),
  };
  const actionErrors: Record<ListAction, string> = {
    regenerateLink: t('lists.actions.errors.regenerateLink'),
    removeMember: t('lists.actions.errors.removeMember'),
    delete: t('lists.actions.errors.delete'),
    leave: t('lists.actions.errors.leave'),
  };
  const shown =
    filter.selected === null ? list.items : itemsOfSupermarket(list.items, filter.selected);
  const grouped = groupBySection(shown);
  const row = (item: ListItem) => (
    <ListItemRow
      key={item.id}
      item={item}
      supermarketName={
        item.type === 'product' && item.product.supermarketId !== null
          ? (supermarketNames.get(item.product.supermarketId) ?? null)
          : null
      }
      onCheckedChange={(checked) => {
        items.setChecked(item.id, checked);
      }}
      onRemove={() => {
        items.remove(item.id);
      }}
      onSectionChange={(section) => {
        items.changeSection(item.id, section);
      }}
    />
  );
  const hidden = filter.selected === null ? 0 : hiddenWithoutSupermarket(list.items);
  const owner = isOwner(list);
  const desktop = useIsDesktop();
  const shareLink = useShareLink(list);

  const totals = (
    <SupermarketTotals
      compact={!desktop}
      totals={list.totals}
      excluded={unpricedItems(list.items).map(
        (item) => item.product.name ?? t('lists.item.unknownProduct'),
      )}
    />
  );
  const checkedCount = list.items.filter((item) => item.checked).length;
  // The side panel: on the right from `md` up, in the "⋯" sheet below it (PD-156, PD-219).
  // `leave` closes the sheet before a link opens another page (PD-220).
  const panel = (leave: () => void) => (
    <>
      {owner && shareLink !== null ? (
        <ShareLinkButton
          link={shareLink.link}
          copied={shareLink.copied}
          onCopy={shareLink.onCopy}
        />
      ) : null}
      {/* The receipts linked to this list, and its spending (PD-189). */}
      <Link
        onClick={leave}
        to={`/receipts?${new URLSearchParams({ list: list.id }).toString()}`}
        className="flex min-h-11 items-center gap-2 font-medium text-primary underline-offset-2 hover:underline"
      >
        <Icon icon={Receipt} size="sm" />
        {t('lists.page.receipts')}
      </Link>
      {/* The recipe book with this list chosen for adding (PD-138, PD-173). */}
      <Link
        onClick={leave}
        to={`/recipes?${new URLSearchParams({ list: list.id }).toString()}`}
        className="flex min-h-11 items-center gap-2 font-medium text-primary underline-offset-2 hover:underline"
      >
        <Icon icon={ChefHat} size="sm" />
        {t('lists.page.recipes')}
      </Link>
      {management.failedAction === null ? null : (
        <Alert>{actionErrors[management.failedAction]}</Alert>
      )}
      {owner ? (
        <MembersPanel
          owner={list.owner}
          members={list.members}
          pending={management.pending}
          onRemoveMember={management.removeMember}
          onRegenerateLink={management.regenerateLink}
        />
      ) : null}
      <ListActions
        listName={list.name}
        role={list.role}
        pending={management.pending}
        onDelete={() => {
          management.deleteList(goHome);
        }}
        onLeave={() => {
          management.leaveList(goHome);
        }}
      />
    </>
  );

  return (
    <section className={cn('flex flex-col gap-6', !desktop && 'pb-16')}>
      <ListHeader
        name={list.name}
        ownerUsername={list.owner.username}
        checked={checkedCount}
        total={list.items.length}
        share={owner && !desktop && shareLink !== null ? shareLink : null}
        options={
          <OptionsSheet label={t('optionsSheet.label')} closeLabel={t('optionsSheet.close')}>
            {panel}
          </OptionsSheet>
        }
      />
      <div className="flex flex-col gap-6 md:grid md:grid-cols-[minmax(0,1fr)_20rem] md:items-start">
        <div className="flex min-w-0 flex-col gap-6">
          <div className="sticky top-0 z-10 -mx-4 bg-surface px-4 py-2 md:static md:mx-0 md:p-0">
            <AddItemForm
              {...addition.form}
              pending={items.adding}
              error={items.addError === null ? null : addErrors[items.addError]}
              onSubmit={() => {
                items.add(
                  { type: 'text', text: addition.form.text, quantity: addition.quantity },
                  addition.reset,
                );
              }}
              onPickProduct={(product) => {
                items.add(
                  { type: 'product', productId: product.id, quantity: addition.quantity },
                  addition.reset,
                );
              }}
            />
          </div>
          {items.failed ? <Alert>{t('lists.page.itemFailed')}</Alert> : null}
          <SupermarketFilter
            chips={supermarketChips(list)}
            selected={filter.selected}
            onSelect={filter.select}
          />
          {hidden === 0 ? null : (
            <Text size="sm" tone="muted">
              {t('lists.filter.hidden', { count: hidden })}
            </Text>
          )}
          {shown.length === 0 ? (
            <Text tone="muted">{t('lists.page.empty')}</Text>
          ) : (
            <ul aria-label={t('lists.page.items')} className="flex flex-col gap-4">
              {grouped.sections.map((group) => (
                <Card
                  key={group.section}
                  as="li"
                  variant="elevated"
                  className="flex flex-col gap-1 p-3"
                >
                  <SectionHeader section={group.section} count={group.items.length} />
                  <ul
                    aria-label={t(`lists.sections.${group.section}`)}
                    className="flex flex-col divide-y divide-border"
                  >
                    {group.items.map(row)}
                  </ul>
                </Card>
              ))}
              {grouped.checked.length === 0 ? null : (
                <Card as="li" variant="elevated" className="p-3">
                  <PurchasedGroup count={grouped.checked.length}>
                    {grouped.checked.map(row)}
                  </PurchasedGroup>
                </Card>
              )}
            </ul>
          )}
        </div>
        {desktop ? (
          <aside aria-label={t('lists.page.panel')} className="sticky top-20 flex flex-col gap-6">
            {totals}
            {panel(() => undefined)}
          </aside>
        ) : null}
      </div>
      {desktop ? null : totals}
    </section>
  );
}

const SUPERMARKET_PARAM = 'supermarket';

/**
 * The supermarket chosen in the `supermarket` URL parameter (PD-86). A value that names no chip,
 * on load or after a polling update removes its last available product, is dropped from the URL,
 * so the view is "Todos".
 */
function useSupermarketFilter(list: ShoppingList) {
  const [searchParams, setSearchParams] = useSearchParams();
  const requested = searchParams.get(SUPERMARKET_PARAM);
  const selected = requested !== null && isSupermarketChip(list, requested) ? requested : null;
  const dropRequested = requested !== null && selected === null;

  useEffect(() => {
    if (dropRequested) {
      setSearchParams(
        (current) => {
          const next = new URLSearchParams(current);
          next.delete(SUPERMARKET_PARAM);
          return next;
        },
        { replace: true },
      );
    }
  }, [dropRequested, setSearchParams]);

  return {
    selected,
    select: (supermarketId: string | null) => {
      setSearchParams((current) => {
        const next = new URLSearchParams(current);
        if (supermarketId === null) {
          next.delete(SUPERMARKET_PARAM);
        } else {
          next.set(SUPERMARKET_PARAM, supermarketId);
        }
        return next;
      });
    },
  };
}

/**
 * The owner's secret link and whether it was just copied (PD-2). The copied state belongs to one
 * token, so a regenerated link starts uncopied. Shared by the header icon and the panel (PD-168).
 */
function useShareLink(list: ShoppingList) {
  const [copiedToken, setCopiedToken] = useState<string | null>(null);
  const token = list.shareToken;
  if (token === null) {
    return null;
  }
  const link = new URL(joinPath(token), window.location.origin).toString();
  return {
    link,
    copied: copiedToken === token,
    onCopy: () => {
      void navigator.clipboard.writeText(link).then(() => {
        setCopiedToken(token);
      });
    },
  };
}

/** Supermarket names by id: the enabled ones, plus any the totals mention. */
function useSupermarketNames(list: ShoppingList): Map<string, string> {
  const supermarkets = useSupermarkets();
  return new Map([
    ...supermarkets.map((supermarket) => [supermarket.id, supermarket.name] as const),
    ...list.totals.map((total) => [total.supermarketId, total.supermarketName] as const),
  ]);
}
