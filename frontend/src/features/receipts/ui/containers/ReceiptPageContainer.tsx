import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';

import { useProductSearch } from '@/features/catalog/application/useProductSearch';
import { formatPrice } from '@/features/catalog/domain/format';
import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { OptionsSheet } from '@/shared/ui/organisms/OptionsSheet/OptionsSheet';
import { ListTogglesPanel } from '@/shared/ui/organisms/ListTogglesPanel/ListTogglesPanel';
import { RecipientsPanel } from '@/shared/ui/organisms/RecipientsPanel/RecipientsPanel';
import { ShareLinkField } from '@/shared/ui/organisms/ShareLinkField/ShareLinkField';
import { SharingActions } from '@/shared/ui/organisms/SharingActions/SharingActions';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

import { useReceiptsApi } from '../../application/receiptsApiContext';
import { useReceipt } from '../../application/useReceipt';
import { useReceiptAiEnabled } from '../../application/useReceiptAiEnabled';
import { useReceiptEditing, type ReceiptEditing } from '../../application/useReceiptEditing';
import { useReceiptLinks } from '../../application/useReceiptLinks';
import { useReceiptManagement } from '../../application/useReceiptManagement';
import {
  hasDifference,
  receiptJoinPath,
  receiptPath,
  receiptsPath,
  type Receipt,
  type ReceiptLine,
} from '../../domain/receipt';
import { LineForm } from '../components/LineForm';
import { ProductPicker, type PickerResults } from '../components/ProductPicker';
import { ReceiptFieldsForm } from '../components/ReceiptFieldsForm';
import { ReceiptLineRow } from '../components/ReceiptLineRow';
import { ReceiptNotFound } from '../components/ReceiptNotFound';
import { RereadAction } from '../components/RereadAction';
import { useUserLists } from './useUserLists';

/** `/receipts/:receiptId`: the review of a receipt (PD-65 to PD-67) and its sharing (PD-182 to PD-186). */
export function ReceiptPageContainer() {
  const { t } = useTranslation();
  const { receiptId = '' } = useParams();
  const state = useReceipt(receiptId);

  switch (state.status) {
    case 'loading':
      return (
        <div role="status">
          <Text tone="muted">{t('receipts.review.loading')}</Text>
        </div>
      );
    case 'notFound':
      return <ReceiptNotFound />;
    case 'error':
      return (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('receipts.review.loadFailed')}</Text>
          <Button variant="secondary" onClick={state.retry}>
            {t('receipts.review.retry')}
          </Button>
        </div>
      );
    case 'success':
      return <ReceiptReview receipt={state.receipt} />;
  }
}

function ReceiptReview({ receipt }: { receipt: Receipt }) {
  const { t } = useTranslation();
  const api = useReceiptsApi();
  const editing = useReceiptEditing(receipt.id);
  // The list the receipts page was showing, kept for the way back (PD-189).
  const [searchParams] = useSearchParams();
  const listId = searchParams.get('list');
  const desktop = useIsDesktop();
  const panel = useReceiptPanel(receipt, listId);

  return (
    <section className="flex flex-col gap-6">
      <div className="flex flex-col gap-1">
        <Link to={receiptsPath(listId)} className="font-sans text-sm text-primary underline">
          {t('receipts.review.back')}
        </Link>
        <div className="flex items-start justify-between gap-3">
          <Text as="h1" size="2xl" weight="bold">
            {t('receipts.review.title', { supermarket: receipt.supermarketName })}
          </Text>
          <OptionsSheet label={t('optionsSheet.label')} closeLabel={t('optionsSheet.close')}>
            {panel}
          </OptionsSheet>
        </div>
        <div className="flex flex-wrap gap-2">
          {receipt.status === 'reading' ? null : (
            <Text as="span" weight="medium">
              {receipt.status === 'confirmed'
                ? t('receipts.review.confirmedStatus')
                : t('receipts.review.draftStatus')}
            </Text>
          )}
          {receipt.role === 'owner' ? null : (
            <Text as="span" tone="muted">
              {t('receipts.review.ownedBy', { username: receipt.owner.username })}
            </Text>
          )}
        </div>
      </div>
      <div className="flex flex-col gap-6 md:grid md:grid-cols-[minmax(0,1fr)_20rem] md:items-start">
        <div className="flex min-w-0 flex-col gap-6">
          <img
            src={api.photoUrl(receipt.id)}
            alt={t('receipts.review.photo')}
            className="max-h-screen w-full max-w-md rounded-lg border border-border object-contain"
          />
          {receipt.lastRereadFailed ? <Alert>{t('receipts.reread.failed')}</Alert> : null}
          {receipt.status === 'reading' ? (
            <div role="status">
              <Text tone="muted">{t('receipts.review.reading')}</Text>
            </div>
          ) : (
            <ReceiptEditor receipt={receipt} editing={editing} />
          )}
        </div>
        {desktop ? (
          <aside
            aria-label={t('receipts.review.panel')}
            className="sticky top-20 flex flex-col gap-6"
          >
            {panel(() => undefined)}
          </aside>
        ) : null}
      </div>
    </section>
  );
}

/**
 * The side panel, sharing and actions: the link, recipients and lists for the owner; duplicate,
 * read again, leave or delete. On the right from `md` up and in the "⋯" sheet below it (PD-219);
 * its state lives with the page, so closing the sheet keeps it. `leave` closes the sheet before an
 * action opens another page (PD-220), and once a re-read starts, so "Leyendo…" shows (PD-237).
 */
function useReceiptPanel(
  receipt: Receipt,
  listId: string | null,
): (leave: () => void) => ReactNode {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const management = useReceiptManagement(receipt.id);
  const links = useReceiptLinks(receipt.id);
  const userLists = useUserLists();
  const shareLink = useShareLink(receipt);
  // Only a draft is read again, and only with the receipt AI (PD-234, PD-236, PD-239).
  const canReread = useReceiptAiEnabled() && receipt.status === 'draft';
  const goToReceipts = () => {
    void navigate(receiptsPath(listId));
  };

  return (leave) => (
    <>
      {shareLink === null ? null : (
        <ShareLinkField
          link={shareLink.link}
          copied={shareLink.copied}
          onCopy={shareLink.onCopy}
          copy={{
            label: t('receipts.share.label'),
            hint: t('receipts.share.hint'),
            copy: t('receipts.share.copy'),
            copied: t('receipts.share.copied'),
          }}
        />
      )}
      {receipt.role === 'owner' ? (
        <RecipientsPanel
          recipients={receipt.recipients}
          pending={management.pending}
          onRemoveRecipient={management.removeRecipient}
          onRegenerateLink={management.regenerateLink}
          copy={{
            title: t('receipts.recipients.title'),
            none: t('receipts.recipients.none'),
            remove: (username) => t('receipts.recipients.remove', { username }),
            regenerate: t('receipts.recipients.regenerate'),
            confirmRegenerate: t('receipts.recipients.confirmRegenerate'),
            confirm: t('receipts.recipients.confirm'),
            cancel: t('receipts.recipients.cancel'),
          }}
        />
      ) : null}
      {receipt.role === 'owner' ? (
        <ListTogglesPanel
          lists={userLists}
          linkedListIds={links.shown(receipt.linkedLists.map((list) => list.id))}
          pending={links.pending}
          failed={links.failed}
          onToggle={(toggledListId, linked) => {
            if (linked) {
              links.link(toggledListId);
            } else {
              links.unlink(toggledListId);
            }
          }}
          copy={{
            title: t('receipts.lists.title'),
            hint: t('receipts.lists.hint'),
            none: t('receipts.lists.none'),
            failed: t('receipts.lists.failed'),
          }}
        />
      ) : null}
      {management.failedAction === null ? null : (
        <Alert>{t(`receipts.actions.errors.${management.failedAction}`)}</Alert>
      )}
      <SharingActions
        canDelete={receipt.role === 'owner'}
        canLeave={receipt.role === 'recipient'}
        pending={management.pending}
        // A receipt still being read has nothing to copy yet (PD-186).
        duplicateDisabled={receipt.status === 'reading'}
        afterDuplicate={
          canReread ? (
            <RereadAction
              pending={management.pending}
              onReread={() => {
                management.reread(leave);
              }}
              copy={{
                action: t('receipts.reread.action'),
                confirmText: t('receipts.reread.confirmText'),
                cancel: t('receipts.actions.cancel'),
              }}
            />
          ) : null
        }
        onDuplicate={() => {
          management.duplicate((copyId) => {
            leave();
            void navigate(receiptPath(copyId, listId));
          });
        }}
        onDelete={() => {
          management.deleteReceipt(goToReceipts);
        }}
        onLeave={() => {
          management.leaveReceipt(goToReceipts);
        }}
        copy={{
          duplicate: t('receipts.actions.duplicate'),
          leave: t('receipts.actions.leave'),
          delete: t('receipts.actions.delete'),
          confirmDelete: t('receipts.actions.confirmDelete'),
          confirm: t('receipts.actions.confirm'),
          cancel: t('receipts.actions.cancel'),
        }}
      />
    </>
  );
}

/**
 * The owner's secret link and whether it was just copied (PD-182). The copied state belongs to
 * one token, so a regenerated link starts uncopied.
 */
function useShareLink(receipt: Receipt) {
  const [copiedToken, setCopiedToken] = useState<string | null>(null);
  const token = receipt.shareToken;
  if (token === null) {
    return null;
  }
  const link = new URL(receiptJoinPath(token), window.location.origin).toString();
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

function ReceiptEditor({ receipt, editing }: { receipt: Receipt; editing: ReceiptEditing }) {
  const { t } = useTranslation();
  const [editingLine, setEditingLine] = useState<string | null>(null);
  const [pickingLine, setPickingLine] = useState<string | null>(null);

  const row = (line: ReceiptLine) => (
    <ReceiptLineRow
      key={line.id}
      line={line}
      pending={editing.pending}
      editing={editingLine === line.id}
      onAccept={(productId) => {
        editing.link(line.id, productId);
      }}
      onChange={() => {
        setPickingLine(line.id);
      }}
      onLeaveUnlinked={() => {
        editing.unlink(line.id);
      }}
      onEdit={() => {
        setEditingLine(line.id);
      }}
      onRemove={() => {
        editing.removeLine(line.id);
      }}
    >
      {editingLine === line.id ? (
        <LineForm
          name={t('receipts.line.edit')}
          submitLabel={t('receipts.line.save')}
          line={line}
          pending={editing.pending}
          onSubmit={(changes) => {
            editing.updateLine(line.id, {
              text: changes.text,
              amountCents: changes.amountCents,
              ...(changes.unit === undefined ? {} : { unit: changes.unit }),
              ...(changes.quantity === undefined ? {} : { quantity: changes.quantity }),
            });
            setEditingLine(null);
          }}
          onCancel={() => {
            setEditingLine(null);
          }}
        />
      ) : null}
      {pickingLine === line.id && editingLine !== line.id ? (
        <PickerContainer
          supermarketId={receipt.supermarketId}
          supermarketName={receipt.supermarketName}
          onPick={(productId) => {
            editing.link(line.id, productId);
            setPickingLine(null);
          }}
          onClose={() => {
            setPickingLine(null);
          }}
        />
      ) : null}
    </ReceiptLineRow>
  );

  return (
    <div className="flex flex-col gap-6">
      <ReceiptFieldsForm
        key={`${receipt.date ?? ''}|${String(receipt.totalCents)}`}
        date={receipt.date}
        totalCents={receipt.totalCents}
        maxDate={todayInMadrid()}
        pending={editing.pending}
        onSave={editing.update}
      />
      <div className="flex flex-col gap-3">
        <Text as="h2" size="lg" weight="bold">
          {t('receipts.review.lines')}
        </Text>
        {receipt.lines.length === 0 ? (
          <Text tone="muted">{t('receipts.review.noLines')}</Text>
        ) : null}
        <ul aria-label={t('receipts.review.lines')} className="flex flex-col gap-2">
          {receipt.lines.map(row)}
        </ul>
        <LineForm
          name={t('receipts.line.add')}
          pending={editing.pending}
          onSubmit={(line, reset) => {
            editing.addLine(line, reset);
          }}
        />
      </div>
      {hasDifference(receipt) ? (
        <Text tone="danger">
          {t('receipts.review.difference', {
            amount: formatPrice(Math.abs(receipt.differenceCents ?? 0)),
          })}
        </Text>
      ) : null}
      {editing.error === null ? null : (
        <Alert>{t(`receipts.review.errors.${editing.error}`)}</Alert>
      )}
      <div>
        <Button
          disabled={editing.pending}
          onClick={() => {
            editing.confirm();
          }}
        >
          {receipt.status === 'confirmed'
            ? t('receipts.review.confirmAgain')
            : t('receipts.review.confirm')}
        </Button>
      </div>
    </div>
  );
}

interface PickerContainerProps {
  supermarketId: string;
  supermarketName: string;
  onPick: (productId: string) => void;
  onClose: () => void;
}

function PickerContainer({
  supermarketId,
  supermarketName,
  onPick,
  onClose,
}: PickerContainerProps) {
  const [text, setText] = useState('');
  const search = useProductSearch({ text, supermarket: supermarketId });
  const results: PickerResults =
    search.status === 'success'
      ? { status: 'success', products: search.data.items }
      : { status: search.status };

  return (
    <ProductPicker
      supermarketName={supermarketName}
      text={text}
      results={results}
      onTextChange={setText}
      onPick={(product) => {
        onPick(product.id);
      }}
      onClose={onClose}
    />
  );
}

/** Today in Madrid, as the API counts receipt days (PD-66). */
function todayInMadrid(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Madrid' }).format(new Date());
}
