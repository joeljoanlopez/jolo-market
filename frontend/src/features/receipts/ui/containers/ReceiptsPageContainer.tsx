import { Plus, Receipt } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';

import { useCurrentUser } from '@/features/auth/application/useCurrentUser';
import { useSupermarkets } from '@/features/catalog/application/useSupermarkets';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { EmptyState } from '@/shared/ui/molecules/EmptyState/EmptyState';

import { useMyReceipts, useSpending } from '../../application/useMyReceipts';
import { useUploadReceipt } from '../../application/useUploadReceipt';
import { isReadingAny, receiptPath, receiptsPath, type MyReceipts } from '../../domain/receipt';
import { ConfirmedReceiptsList } from '../components/ConfirmedReceiptsList';
import { MonthlySpending } from '../components/MonthlySpending';
import { PendingReceiptsList } from '../components/PendingReceiptsList';
import { UploadReceiptForm } from '../components/UploadReceiptForm';
import { useUserLists } from './useUserLists';

/**
 * `/receipts`: every receipt the user can reach and their spending (PD-185, PD-190); with
 * `?list=`, only those linked to that list and its spending, and uploads are linked to it (PD-189).
 */
export function ReceiptsPageContainer() {
  const { t } = useTranslation();
  const [searchParams] = useSearchParams();
  const listId = searchParams.get('list');
  const receipts = useMyReceipts(listId);
  const reading = receipts.status === 'success' && isReadingAny(receipts.receipts.pending);
  const spending = useSpending(listId, reading);
  const listName = useUserLists()?.find((list) => list.id === listId)?.name;
  const [uploading, setUploading] = useState(false);

  if (receipts.status === 'notFound') {
    return (
      <section className="flex flex-col gap-2">
        <Text as="h1" size="2xl" weight="bold">
          {t('receipts.page.listNotFoundTitle')}
        </Text>
        <Text tone="muted">{t('receipts.page.listNotFound')}</Text>
        <AllReceiptsLink />
      </section>
    );
  }

  return (
    <section className="flex flex-col gap-6">
      <div className="flex flex-col gap-1">
        {listId === null ? null : <AllReceiptsLink />}
        <div className="flex items-center justify-between gap-3">
          <Text as="h1" size="2xl" weight="bold">
            {listName === undefined
              ? t('receipts.page.title')
              : t('receipts.page.listTitle', { list: listName })}
          </Text>
          {uploading ? null : (
            <Button
              className="h-11"
              onClick={() => {
                setUploading(true);
              }}
            >
              <Icon icon={Plus} size="sm" />
              {t('receipts.upload.open')}
            </Button>
          )}
        </div>
      </div>
      {uploading ? (
        <UploadContainer
          listId={listId}
          onClose={() => {
            setUploading(false);
          }}
        />
      ) : null}
      {receipts.status === 'loading' ? (
        <div role="status">
          <Text tone="muted">{t('receipts.page.loading')}</Text>
        </div>
      ) : null}
      {receipts.status === 'error' ? (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('receipts.page.loadFailed')}</Text>
          <Button variant="secondary" onClick={receipts.retry}>
            {t('receipts.page.retry')}
          </Button>
        </div>
      ) : null}
      {receipts.status === 'success' ? (
        <ReceiptGroups
          receipts={receipts.receipts}
          listId={listId}
          onUpload={() => {
            setUploading(true);
          }}
        />
      ) : null}
      {receipts.status === 'success' && spending.status === 'success' ? (
        <MonthlySpending months={spending.months} />
      ) : null}
    </section>
  );
}

function AllReceiptsLink() {
  const { t } = useTranslation();

  return (
    <Link to={receiptsPath()} className="font-sans text-sm text-primary underline">
      {t('receipts.page.all')}
    </Link>
  );
}

interface ReceiptGroupsProps {
  receipts: MyReceipts;
  listId: string | null;
  onUpload: () => void;
}

function ReceiptGroups({ receipts, listId, onUpload }: ReceiptGroupsProps) {
  const { t } = useTranslation();
  const session = useCurrentUser();
  const currentUserId = session.status === 'authenticated' ? session.user.id : null;
  const reviewHref = (receiptId: string) => receiptPath(receiptId, listId);

  if (receipts.pending.length === 0 && receipts.confirmed.length === 0) {
    return (
      <EmptyState
        icon={Receipt}
        title={t('receipts.page.emptyTitle')}
        description={t('receipts.page.emptyHint')}
        action={{ label: t('receipts.page.emptyAction'), onClick: onUpload }}
      />
    );
  }

  return (
    <>
      <PendingReceiptsList
        receipts={receipts.pending}
        currentUserId={currentUserId}
        reviewHref={reviewHref}
      />
      <ConfirmedReceiptsList
        receipts={receipts.confirmed}
        currentUserId={currentUserId}
        reviewHref={reviewHref}
      />
    </>
  );
}

/** The upload form; after an upload the user stays here and sees the receipt being read (PD-193). */
function UploadContainer({ listId, onClose }: { listId: string | null; onClose: () => void }) {
  const { t } = useTranslation();
  const upload = useUploadReceipt(listId);
  const supermarkets = useSupermarkets();

  return (
    <div className="flex flex-col items-start gap-2">
      <UploadReceiptForm
        supermarkets={supermarkets}
        pending={upload.pending}
        error={upload.error === null ? null : t(`receipts.upload.errors.${upload.error}`)}
        onUpload={(supermarketId, photo) => {
          upload.upload(supermarketId, photo, onClose);
        }}
      />
      <Button variant="secondary" onClick={onClose}>
        {t('receipts.upload.cancel')}
      </Button>
    </div>
  );
}
