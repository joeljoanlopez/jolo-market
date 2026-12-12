import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeReceiptsApi, type StoredReceipt } from '@/test/FakeReceiptsApi';
import { JOAN, MARIA } from '@/test/FakeShoppingLists';
import { FakeViewport } from '@/test/FakeViewport';
import { renderApp } from '@/test/renderApp';
import { ServerError } from '@/shared/http/errors';

const copy = es.receipts;
const withReceiptAi = { ...maria, receiptAiEnabled: true };

function setUp(receipt: Partial<StoredReceipt> = {}) {
  const receipts = new FakeReceiptsApi();
  const seeded = receipts.seed({ date: '2026-11-14', totalCents: 534, ...receipt });
  return { receipts, receiptId: seeded.id };
}

function renderReview(
  { receipts, receiptId }: ReturnType<typeof setUp>,
  { user = withReceiptAi, desktop = true } = {},
) {
  return renderApp(`/receipts/${receiptId}`, {
    auth: FakeAuthGateway.loggedInAs(user),
    lists: receipts.lists,
    receipts,
    viewport: new FakeViewport(desktop),
  });
}

async function panel() {
  return screen.findByRole('complementary', { name: copy.review.panel });
}

describe('ReceiptPageContainer: reading a receipt again (E28.11, PD-234 to PD-239)', () => {
  it('shows "Volver a leer" next to "Duplicar" on a draft when the receipt AI is configured', async () => {
    renderReview(setUp());

    const aside = await panel();
    const buttons = within(aside)
      .getAllByRole('button')
      .map((button) => button.textContent);
    expect(buttons.indexOf(copy.reread.action)).toBe(buttons.indexOf(copy.actions.duplicate) + 1);
  });

  it('asks first, then reads it again and shows it being read', async () => {
    const context = setUp();
    renderReview(context);
    const user = userEvent.setup();

    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));
    expect(within(await panel()).getByText(copy.reread.confirmText)).toBeVisible();
    expect(context.receipts.calls).not.toContain(`reread ${context.receiptId}`);
    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));

    expect(await screen.findByText(copy.review.reading)).toBeInTheDocument();
    expect(context.receipts.receipts.get(context.receiptId)?.status).toBe('reading');
    expect(screen.queryByRole('button', { name: copy.review.confirm })).not.toBeInTheDocument();
  });

  it('does nothing when the question is cancelled', async () => {
    const context = setUp();
    renderReview(context);
    const user = userEvent.setup();

    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));
    await user.click(within(await panel()).getByRole('button', { name: copy.actions.cancel }));

    expect(within(await panel()).queryByText(copy.reread.confirmText)).toBeNull();
    expect(context.receipts.calls).not.toContain(`reread ${context.receiptId}`);
  });

  it('shows the new draft once the worker has read it', async () => {
    const context = setUp();
    renderReview(context);
    const user = userEvent.setup();
    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));
    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));
    await screen.findByText(copy.review.reading);

    context.receipts.finishReading(context.receiptId);

    expect(
      await screen.findByRole('button', { name: copy.review.confirm }, { timeout: 7000 }),
    ).toBeInTheDocument();
  }, 10_000);

  it('says so and keeps the draft when it cannot be read again (PD-236)', async () => {
    const context = setUp();
    context.receipts.changeError = new ServerError({
      type: 'about:blank',
      title: 'Bad Gateway',
      status: 502,
    });
    renderReview(context);
    const user = userEvent.setup();

    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));
    await user.click(within(await panel()).getByRole('button', { name: copy.reread.action }));

    expect(await screen.findByText(copy.actions.errors.reread)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: copy.review.confirm })).toBeInTheDocument();
  });

  it('is not offered without the receipt AI (PD-236)', async () => {
    renderReview(setUp(), { user: maria });

    const aside = await panel();
    expect(within(aside).getByRole('button', { name: copy.actions.duplicate })).toBeVisible();
    expect(within(aside).queryByRole('button', { name: copy.reread.action })).toBeNull();
  });

  it('is not offered on a confirmed receipt (PD-234)', async () => {
    renderReview(setUp({ status: 'confirmed' }));

    const aside = await panel();
    expect(within(aside).getByRole('button', { name: copy.actions.duplicate })).toBeVisible();
    expect(within(aside).queryByRole('button', { name: copy.reread.action })).toBeNull();
  });

  it('is not offered on a receipt being read (PD-234)', async () => {
    renderReview(setUp({ status: 'reading', date: null, totalCents: null }));

    const aside = await panel();
    expect(within(aside).getByRole('button', { name: copy.actions.duplicate })).toBeVisible();
    expect(within(aside).queryByRole('button', { name: copy.reread.action })).toBeNull();
  });

  it('is offered to a recipient too (PD-235)', async () => {
    renderReview(setUp({ owner: JOAN, recipients: [MARIA] }));

    expect(within(await panel()).getByRole('button', { name: copy.reread.action })).toBeVisible();
  });

  it('is in the "⋯" sheet on a phone, which closes to show it being read (PD-239)', async () => {
    const context = setUp();
    renderReview(context, { desktop: false });
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: es.optionsSheet.label }));
    const sheet = screen.getByRole('dialog', { name: es.optionsSheet.label });
    await user.click(within(sheet).getByRole('button', { name: copy.reread.action }));
    await user.click(within(sheet).getByRole('button', { name: copy.reread.action }));

    await waitFor(() => {
      expect(screen.queryByRole('dialog', { name: es.optionsSheet.label })).not.toBeInTheDocument();
    });
    expect(await screen.findByText(copy.review.reading)).toBeInTheDocument();
  });
});

describe('ReceiptPageContainer: a re-read that read nothing (E28.12, PD-238)', () => {
  it('tells everyone who opens it that the previous draft was kept', async () => {
    renderReview(setUp({ lastRereadFailed: true, owner: JOAN, recipients: [MARIA] }), {
      user: maria,
    });

    expect(await screen.findByText(copy.reread.failed)).toBeInTheDocument();
  });

  it('stops telling it after the next edit', async () => {
    const context = setUp({ lastRereadFailed: true });
    renderReview(context);
    const user = userEvent.setup();
    await screen.findByText(copy.reread.failed);

    await user.clear(screen.getByLabelText(copy.review.total, { exact: true }));
    await user.type(screen.getByLabelText(copy.review.total, { exact: true }), '6,00');
    await user.click(screen.getByRole('button', { name: copy.review.save }));

    await waitFor(() => {
      expect(screen.queryByText(copy.reread.failed)).not.toBeInTheDocument();
    });
  });

  it('says nothing when the last re-read did not fail', async () => {
    renderReview(setUp());

    await panel();
    expect(screen.queryByText(copy.reread.failed)).not.toBeInTheDocument();
  });
});
