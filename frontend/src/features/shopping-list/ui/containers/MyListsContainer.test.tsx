import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeShoppingLists, JOAN } from '@/test/FakeShoppingLists';
import type { ListItem } from '../../domain/shoppingList';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.lists;

function textItem(id: string, checked: boolean): ListItem {
  return {
    id,
    position: 0,
    quantity: 1,
    checked,
    type: 'text',
    text: id,
    section: 'other',
    sectionOverride: null,
  };
}

function cardOf(name: string): HTMLElement {
  const card = screen.getByRole('link', { name }).closest('li');
  if (card === null) {
    throw new Error(`No card for ${name}`);
  }
  return card;
}

function renderHome(lists: FakeShoppingLists) {
  return renderApp('/', { auth: FakeAuthGateway.loggedInAs(maria), lists });
}

describe('MyListsContainer (home page)', () => {
  it('shows the lists I own and the ones shared with me, with my role and their size', async () => {
    const lists = new FakeShoppingLists();
    lists.seed({ name: 'Compra semanal' });
    lists.seed({ name: 'Cena del sábado', owner: JOAN, members: [lists.currentUser] });
    renderHome(lists);

    const list = await screen.findByRole('list', { name: copy.mine.title });
    const [first, second] = within(list).getAllByRole('listitem');
    expect(within(first ?? list).getByRole('link', { name: 'Compra semanal' })).toHaveAttribute(
      'href',
      '/lists/list-1',
    );
    expect(first).toHaveTextContent(copy.mine.owned);
    expect(first).toHaveTextContent('Lista vacía');
    expect(second).toHaveTextContent('Cena del sábado');
    expect(second).toHaveTextContent('Compartida por joan');
  });

  it('shows how many items are bought with a progress bar (PD-160)', async () => {
    const lists = new FakeShoppingLists();
    lists.seed({
      name: 'Parcial',
      items: [
        textItem('a', true),
        textItem('b', false),
        textItem('c', false),
        textItem('d', false),
      ],
    });
    renderHome(lists);

    await screen.findByRole('link', { name: 'Parcial' });
    const card = cardOf('Parcial');
    expect(card).toHaveTextContent('1 de 4 comprados');
    expect(within(card).getByRole('progressbar', { name: 'Progreso de Parcial' })).toHaveAttribute(
      'aria-valuenow',
      '25',
    );
    expect(within(card).queryByText(copy.mine.complete)).not.toBeInTheDocument();
  });

  it('shows an empty list without a bar (PD-160)', async () => {
    const lists = new FakeShoppingLists();
    lists.seed({ name: 'Vacía' });
    renderHome(lists);

    await screen.findByRole('link', { name: 'Vacía' });
    const card = cardOf('Vacía');
    expect(card).toHaveTextContent(copy.mine.noItems);
    expect(within(card).queryByRole('progressbar')).not.toBeInTheDocument();
    expect(within(card).queryByText(copy.mine.complete)).not.toBeInTheDocument();
  });

  it('shows a full bar and the "Completa" badge when every item is checked (PD-160)', async () => {
    const lists = new FakeShoppingLists();
    lists.seed({ name: 'Hecha', items: [textItem('a', true), textItem('b', true)] });
    renderHome(lists);

    await screen.findByRole('link', { name: 'Hecha' });
    const card = cardOf('Hecha');
    expect(card).toHaveTextContent('2 de 2 comprados');
    expect(within(card).getByRole('progressbar')).toHaveAttribute('aria-valuenow', '100');
    expect(within(card).getByText(copy.mine.complete)).toBeVisible();
  });

  it('shows an empty state whose action opens the create form (PD-158, PD-164)', async () => {
    renderHome(new FakeShoppingLists());
    const user = userEvent.setup();

    expect(await screen.findByText(copy.mine.empty)).toBeVisible();
    expect(screen.queryByLabelText(copy.create.name)).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: copy.mine.createFirst }));

    expect(screen.getByLabelText(copy.create.name)).toHaveFocus();
  });

  it('keeps the create form hidden until "Nueva lista" is pressed and closes it on cancel (PD-164)', async () => {
    const lists = new FakeShoppingLists();
    lists.seed({ name: 'Una' });
    renderHome(lists);
    const user = userEvent.setup();

    await screen.findByRole('link', { name: 'Una' });
    expect(screen.queryByLabelText(copy.create.name)).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: copy.create.open }));
    expect(screen.getByLabelText(copy.create.name)).toHaveFocus();

    await user.click(screen.getByRole('button', { name: copy.create.cancel }));

    expect(screen.queryByLabelText(copy.create.name)).not.toBeInTheDocument();
  });

  it('creates a list and opens it', async () => {
    const lists = new FakeShoppingLists();
    const router = renderHome(lists);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.create.open }));
    await user.type(screen.getByLabelText(copy.create.name), 'Barbacoa');
    await user.click(screen.getByRole('button', { name: copy.create.submit }));

    await screen.findByRole('heading', { level: 1, name: 'Barbacoa' });
    expect(locationOf(router)).toBe('/lists/list-1');
  });

  it('rejects an empty name without creating anything (PD-45)', async () => {
    const lists = new FakeShoppingLists();
    renderHome(lists);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.create.open }));
    await user.type(screen.getByLabelText(copy.create.name), '   ');
    await user.click(screen.getByRole('button', { name: copy.create.submit }));

    expect(await screen.findByText(copy.create.invalid)).toBeVisible();
    expect(lists.lists.size).toBe(0);
  });

  it('keeps the product search of the home page', async () => {
    renderHome(new FakeShoppingLists());

    expect(await screen.findByRole('searchbox', { name: es.home.searchLabel })).toBeVisible();
  });
});
