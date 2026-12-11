import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import { formatPrice } from '@/features/catalog/domain/format';
import { aProduct } from '@/features/catalog/ui/components/testProduct';
import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeProductCatalog } from '@/test/FakeProductCatalog';
import { FakeReceiptsApi, type StoredReceipt } from '@/test/FakeReceiptsApi';
import { JOAN, MARIA } from '@/test/FakeShoppingLists';
import { FakeViewport } from '@/test/FakeViewport';
import { locationOf, renderApp } from '@/test/renderApp';

import type { ReceiptLine } from '../../domain/receipt';

const copy = es.receipts;

function asShown(text: string | null): string {
  return (text ?? '').replace(/\s/gu, ' ');
}

const milkLine: ReceiptLine = {
  id: 'line-milk',
  kind: 'product',
  text: 'LECHE ENT.',
  quantity: { unit: 'units', value: 6 },
  amountCents: 534,
  linkedProduct: null,
  suggestedProduct: {
    id: 'product-milk',
    name: 'Leche entera',
    brand: 'Hacendado',
    available: true,
  },
};

function setUp(receipt: Partial<StoredReceipt> = {}) {
  const receipts = new FakeReceiptsApi();
  const seeded = receipts.seed({
    date: '2026-11-14',
    totalCents: 534,
    lines: [milkLine],
    ...receipt,
  });
  const catalog = new FakeProductCatalog();
  catalog.respond = (params) =>
    Promise.resolve({
      items: [
        aProduct({
          id: 'product-bread',
          name: 'Pan de molde',
          supermarket: { id: 'mercadona', name: 'Mercadona' },
        }),
      ],
      page: 1,
      perPage: 20,
      total: params.supermarket === 'mercadona' ? 1 : 0,
      cheapestUnitPriceCents: {},
      approximate: false,
    });
  return { receipts, catalog, receiptId: seeded.id };
}

/** On a PC by default, where the side panel stays on the right (PD-219). */
function renderReview(
  { receipts, catalog, receiptId }: ReturnType<typeof setUp>,
  path = `/receipts/${receiptId}`,
  { desktop = true } = {},
) {
  return renderApp(path, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: receipts.lists,
    receipts,
    catalog,
    viewport: new FakeViewport(desktop),
  });
}

async function panel() {
  return screen.findByRole('complementary', { name: copy.review.panel });
}

async function lineRow(text: string) {
  const lines = await screen.findByRole('list', { name: copy.review.lines });
  const row = within(lines)
    .getAllByRole('listitem')
    .find((item) => item.textContent.includes(text));
  if (row === undefined) {
    throw new Error(`No line "${text}".`);
  }
  return row;
}

describe('ReceiptPageContainer', () => {
  it('shows the photo, the date, the total and the lines with their product', async () => {
    const context = setUp();
    renderReview(context);

    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: copy.review.title.replace('{{supermarket}}', 'Mercadona'),
      }),
    ).toBeInTheDocument();
    expect(screen.getByRole('img', { name: copy.review.photo })).toHaveAttribute(
      'src',
      `/api/receipts/${context.receiptId}/photo`,
    );
    expect(screen.getByLabelText(copy.review.date)).toHaveValue('2026-11-14');
    expect(screen.getByLabelText(copy.review.total)).toHaveValue('5,34');
    const row = await lineRow('LECHE ENT.');
    expect(asShown(row.textContent)).toContain('6 ud');
    expect(asShown(row.textContent)).toContain(asShown(formatPrice(534)));
    expect(row).toHaveTextContent(copy.line.suggested);
    expect(row).toHaveTextContent('Leche entera');
  });

  it('edits the date and the total', async () => {
    const context = setUp({ date: null, totalCents: null });
    renderReview(context);

    await userEvent.type(await screen.findByLabelText(copy.review.date), '2026-11-13');
    await userEvent.type(screen.getByLabelText(copy.review.total), '12,50');
    await userEvent.click(screen.getByRole('button', { name: copy.review.save }));

    await waitFor(() => {
      expect(context.receipts.calls).toContain('update {"date":"2026-11-13","totalCents":1250}');
    });
  });

  it('accepts a suggestion, links another product through the search of its supermarket, and leaves a line unlinked (PD-67)', async () => {
    const context = setUp();
    renderReview(context);

    await userEvent.click(
      within(await lineRow('LECHE ENT.')).getByRole('button', { name: copy.line.accept }),
    );
    await waitFor(() => {
      expect(context.receipts.calls).toContain('link line-milk product-milk');
    });
    expect(await lineRow('LECHE ENT.')).toHaveTextContent(copy.line.linked);

    await userEvent.click(
      within(await lineRow('LECHE ENT.')).getByRole('button', { name: copy.line.change }),
    );
    await userEvent.type(
      screen.getByLabelText(copy.line.search.replace('{{supermarket}}', 'Mercadona')),
      'pan molde',
    );
    await userEvent.click(
      await screen.findByRole('button', {
        name: copy.line.pick.replace('{{name}}', 'Pan de molde'),
      }),
    );
    await waitFor(() => {
      expect(context.receipts.calls).toContain('link line-milk product-bread');
    });
    expect(context.catalog.searches.at(-1)).toMatchObject({ supermarket: 'mercadona' });

    await userEvent.click(
      within(await lineRow('LECHE ENT.')).getByRole('button', { name: copy.line.leaveUnlinked }),
    );
    await waitFor(() => {
      expect(context.receipts.calls).toContain('unlink line-milk');
    });
  });

  it('adds a product line in kg and a discount line, edits and removes lines', async () => {
    const context = setUp();
    renderReview(context);

    const add = await screen.findByRole('form', { name: copy.line.add });
    await userEvent.type(within(add).getByLabelText(copy.line.text), 'PLATANO');
    await userEvent.selectOptions(within(add).getByLabelText(copy.line.unit), 'kg');
    await userEvent.type(within(add).getByLabelText(copy.line.quantity), '0,532');
    await userEvent.type(within(add).getByLabelText(copy.line.amount), '1,20');
    await userEvent.click(within(add).getByRole('button', { name: copy.line.add }));
    expect(asShown((await lineRow('PLATANO')).textContent)).toContain('0,532 kg');

    await userEvent.selectOptions(within(add).getByLabelText(copy.line.kind), 'discount');
    expect(within(add).queryByLabelText(copy.line.quantity)).not.toBeInTheDocument();
    await userEvent.type(within(add).getByLabelText(copy.line.text), 'DTO');
    await userEvent.type(within(add).getByLabelText(copy.line.amount), '0,50');
    await userEvent.click(within(add).getByRole('button', { name: copy.line.add }));
    expect(await lineRow('DTO')).toHaveTextContent(copy.line.discount);

    await userEvent.click(
      within(await lineRow('PLATANO')).getByRole('button', { name: copy.line.edit }),
    );
    const edit = screen.getByRole('form', { name: copy.line.edit });
    await userEvent.clear(within(edit).getByLabelText(copy.line.text));
    await userEvent.type(within(edit).getByLabelText(copy.line.text), 'PLATANO CANARIAS');
    await userEvent.click(within(edit).getByRole('button', { name: copy.line.save }));
    await waitFor(() => {
      expect(
        context.receipts.calls.some((call) => call.includes('"text":"PLATANO CANARIAS"')),
      ).toBe(true);
    });

    await userEvent.click(
      within(await lineRow('DTO')).getByRole('button', { name: copy.line.remove }),
    );
    await waitFor(() => {
      expect(screen.queryByText('DTO')).not.toBeInTheDocument();
    });
  });

  it('refuses an amount or a quantity it cannot read', async () => {
    const context = setUp();
    renderReview(context);

    const add = await screen.findByRole('form', { name: copy.line.add });
    await userEvent.type(within(add).getByLabelText(copy.line.text), 'PAN');
    await userEvent.type(within(add).getByLabelText(copy.line.quantity), '1,5');
    await userEvent.type(within(add).getByLabelText(copy.line.amount), '1');
    await userEvent.click(within(add).getByRole('button', { name: copy.line.add }));

    expect(within(add).getByText(copy.review.errors.quantity)).toBeInTheDocument();
    expect(context.receipts.calls.filter((call) => call.startsWith('add'))).toEqual([]);
  });

  it('warns about a difference but still confirms (PD-66)', async () => {
    const context = setUp({ totalCents: 600 });
    renderReview(context);

    expect(
      await screen.findByText(
        asShown(copy.review.difference.replace('{{amount}}', formatPrice(66))),
        { normalizer: asShown },
      ),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: copy.review.confirm }));

    await waitFor(() => {
      expect(screen.getByText(copy.review.confirmedStatus)).toBeInTheDocument();
    });
    expect(screen.getByRole('button', { name: copy.review.confirmAgain })).toBeInTheDocument();
  });

  it('says why a receipt without a date cannot be confirmed', async () => {
    const context = setUp({ date: null });
    renderReview(context);

    await userEvent.click(await screen.findByRole('button', { name: copy.review.confirm }));

    expect(await screen.findByText(copy.review.errors.invalid)).toBeInTheDocument();
  });

  it('shows a receipt still being read without its editor', async () => {
    const context = setUp({ status: 'reading', date: null, totalCents: null, lines: [] });
    renderReview(context);

    expect(await screen.findByText(copy.review.reading)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: copy.review.confirm })).not.toBeInTheDocument();
  });

  it('shows the not-found state to someone without access (PD-182)', async () => {
    const context = setUp({ owner: JOAN });
    renderReview(context);

    expect(
      await screen.findByRole('heading', { level: 1, name: copy.notFound.title }),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: copy.notFound.back })).toHaveAttribute(
      'href',
      '/receipts',
    );
  });

  it('goes back to the receipts, keeping the list it came from', async () => {
    const context = setUp();
    renderReview(context, `/receipts/${context.receiptId}?list=list-7`);

    expect(await screen.findByRole('link', { name: copy.review.back })).toHaveAttribute(
      'href',
      '/receipts?list=list-7',
    );
  });
});

describe('ReceiptPageContainer for the owner (PD-182 to PD-184)', () => {
  it('shows the share link, who follows it and a toggle per list', async () => {
    const context = setUp({ recipients: [JOAN] });
    const casa = context.receipts.lists.seed({ name: 'Casa' });
    context.receipts.lists.seed({ name: 'Piso' });
    renderReview(context);

    const aside = await panel();
    expect(within(aside).getByLabelText(copy.share.label)).toHaveValue(
      `${window.location.origin}/receipts/join/receipt-token-${context.receiptId}`,
    );
    const recipients = within(aside).getByRole('region', { name: copy.recipients.title });
    expect(recipients).toHaveTextContent('joan');

    await userEvent.click(await within(aside).findByRole('checkbox', { name: 'Casa' }));

    await waitFor(() => {
      expect(context.receipts.receipts.get(context.receiptId)?.linkedListIds).toEqual([casa.id]);
    });
    expect(within(aside).getByRole('checkbox', { name: 'Casa' })).toBeChecked();
    expect(within(aside).getByRole('checkbox', { name: 'Piso' })).not.toBeChecked();
  });

  it('removes a recipient', async () => {
    const context = setUp({ recipients: [JOAN] });
    renderReview(context);

    await userEvent.click(
      within(await panel()).getByRole('button', {
        name: copy.recipients.remove.replace('{{username}}', 'joan'),
      }),
    );

    expect(await within(await panel()).findByText(copy.recipients.none)).toBeInTheDocument();
  });

  it('deletes the receipt after asking, and goes back to the receipts (PD-42)', async () => {
    const context = setUp();
    const router = renderReview(context);

    await userEvent.click(within(await panel()).getByRole('button', { name: copy.actions.delete }));
    expect(screen.getByText(copy.actions.confirmDelete)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: copy.actions.confirm }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/receipts');
    });
    expect(context.receipts.receipts.has(context.receiptId)).toBe(false);
  });

  it('cannot leave its own receipt', async () => {
    const context = setUp();
    renderReview(context);

    const aside = await panel();
    expect(within(aside).queryByRole('button', { name: copy.actions.leave })).toBeNull();
  });
});

describe('ReceiptPageContainer for a recipient (PD-182, PD-184)', () => {
  it('names the owner, hides the sharing and deletion, and lets them stop following', async () => {
    const context = setUp({ owner: JOAN, recipients: [MARIA] });
    const router = renderReview(context);

    expect(
      await screen.findByText(copy.review.ownedBy.replace('{{username}}', 'joan')),
    ).toBeInTheDocument();
    const aside = await panel();
    expect(within(aside).queryByLabelText(copy.share.label)).toBeNull();
    expect(within(aside).queryByRole('region', { name: copy.recipients.title })).toBeNull();
    expect(within(aside).queryByRole('region', { name: copy.lists.title })).toBeNull();
    expect(within(aside).queryByRole('button', { name: copy.actions.delete })).toBeNull();

    await userEvent.click(within(aside).getByRole('button', { name: copy.actions.leave }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/receipts');
    });
    expect(context.receipts.receipts.get(context.receiptId)?.recipients).toEqual([]);
  });

  it('still reviews and confirms it', async () => {
    const context = setUp({ owner: JOAN, recipients: [MARIA] });
    renderReview(context);

    await userEvent.click(await screen.findByRole('button', { name: copy.review.confirm }));

    await waitFor(() => {
      expect(context.receipts.receipts.get(context.receiptId)?.status).toBe('confirmed');
    });
  });
});

describe('ReceiptPageContainer for a member of a linked list (PD-183, PD-184)', () => {
  it('neither leaves nor deletes it', async () => {
    const context = setUp({ owner: JOAN });
    const piso = context.receipts.lists.seed({ owner: JOAN, members: [MARIA] });
    context.receipts.receipts.get(context.receiptId)?.linkedListIds.push(piso.id);
    renderReview(context);

    const aside = await panel();
    expect(within(aside).getByRole('button', { name: copy.actions.duplicate })).toBeEnabled();
    expect(within(aside).queryByRole('button', { name: copy.actions.leave })).toBeNull();
    expect(within(aside).queryByRole('button', { name: copy.actions.delete })).toBeNull();
  });
});

describe('ReceiptPageContainer duplicating (PD-186)', () => {
  it('duplicates the receipt and opens the copy', async () => {
    const context = setUp({ owner: JOAN, recipients: [MARIA] });
    const router = renderReview(context, `/receipts/${context.receiptId}?list=list-7`);

    await userEvent.click(
      within(await panel()).getByRole('button', { name: copy.actions.duplicate }),
    );

    await waitFor(() => {
      expect(locationOf(router)).not.toBe(`/receipts/${context.receiptId}?list=list-7`);
    });
    const copyOf = [...context.receipts.receipts.values()].find(
      (receipt) => receipt.duplicatedFrom === context.receiptId,
    );
    expect(copyOf?.owner).toEqual(MARIA);
    expect(locationOf(router)).toBe(`/receipts/${copyOf?.id ?? ''}?list=list-7`);
    expect(
      await screen.findByRole('complementary', { name: copy.review.panel }),
    ).toBeInTheDocument();
  });

  it('cannot duplicate a receipt still being read', async () => {
    const context = setUp({ status: 'reading', date: null, totalCents: null, lines: [] });
    renderReview(context);

    expect(
      within(await panel()).getByRole('button', { name: copy.actions.duplicate }),
    ).toBeDisabled();
  });
});

describe('ReceiptPageContainer: options sheet on a phone (E26.4)', () => {
  const onPhone = { desktop: false };
  const optionsButton = () => screen.findByRole('button', { name: es.optionsSheet.label });
  const sheet = () => screen.getByRole('dialog', { name: es.optionsSheet.label });

  it('keeps the side panel on a PC, without "⋯" (PD-219)', async () => {
    const context = setUp();
    renderReview(context);

    expect(within(await panel()).getByLabelText(copy.share.label)).toBeVisible();
    expect(screen.queryByRole('button', { name: es.optionsSheet.label })).not.toBeInTheDocument();
  });

  it('opens the side panel from "⋯" next to the title, not after the lines (PD-219)', async () => {
    const context = setUp({ recipients: [JOAN] });
    context.receipts.lists.seed({ name: 'Casa' });
    renderReview(context, undefined, onPhone);
    const user = userEvent.setup();

    await lineRow('LECHE ENT.');
    expect(
      screen.queryByRole('complementary', { name: copy.review.panel }),
    ).not.toBeInTheDocument();
    expect(screen.queryByLabelText(copy.share.label)).not.toBeInTheDocument();
    await user.click(await optionsButton());

    expect(within(sheet()).getByLabelText(copy.share.label)).toBeVisible();
    expect(within(sheet()).getByRole('region', { name: copy.recipients.title })).toBeVisible();
    expect(await within(sheet()).findByRole('checkbox', { name: 'Casa' })).toBeVisible();
    expect(within(sheet()).getByRole('button', { name: copy.actions.delete })).toBeVisible();
  });

  it('links the receipt to a list from the sheet and keeps it open with the list checked (PD-220)', async () => {
    const context = setUp();
    const casa = context.receipts.lists.seed({ name: 'Casa' });
    renderReview(context, undefined, onPhone);
    const user = userEvent.setup();

    await user.click(await optionsButton());
    await user.click(await within(sheet()).findByRole('checkbox', { name: 'Casa' }));

    await waitFor(() => {
      expect(context.receipts.receipts.get(context.receiptId)?.linkedListIds).toEqual([casa.id]);
    });
    expect(within(sheet()).getByRole('checkbox', { name: 'Casa' })).toBeChecked();
  });

  it('closes the sheet when "Duplicar" opens the copy (PD-220)', async () => {
    const context = setUp({ owner: JOAN, recipients: [MARIA] });
    const router = renderReview(context, undefined, onPhone);
    const user = userEvent.setup();

    await user.click(await optionsButton());
    await user.click(within(sheet()).getByRole('button', { name: copy.actions.duplicate }));

    await waitFor(() => {
      expect(locationOf(router)).not.toBe(`/receipts/${context.receiptId}`);
    });
    expect(screen.queryByRole('dialog', { name: es.optionsSheet.label })).not.toBeInTheDocument();
  });
});
