import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactElement } from 'react';
import { MemoryRouter, useLocation } from 'react-router';
import { describe, expect, it, vi } from 'vitest';

import { formatPrice } from '@/features/catalog/domain/format';
import es from '@/shared/i18n/locales/es.json';
import { ViewportContext } from '@/shared/ui/viewport/viewportContext';
import { FakeViewport } from '@/test/FakeViewport';
import { renderWithProviders as renderWithoutRouter } from '@/test/render';

import type { SectionId } from '../../domain/sections';
import type { ListItem, ListProduct, ProductItem } from '../../domain/shoppingList';
import { ListItemRow } from './ListItemRow';

const MILK: ListProduct = {
  id: 'product-milk',
  name: 'Leche entera',
  brand: 'Hacendado',
  supermarketId: 'mercadona',
  priceCents: 125,
  imageUrl: 'https://img.example/leche.jpg',
  available: true,
  section: 'other',
};

const UNKNOWN: ListProduct = {
  id: 'gone',
  name: null,
  brand: null,
  supermarketId: null,
  priceCents: null,
  imageUrl: null,
  available: false,
  section: 'other',
};

function aProductItem(
  product: Partial<ListProduct> = {},
  checked = false,
  quantity = 1,
): ProductItem {
  return {
    id: 'item-1',
    position: 0,
    quantity,
    checked,
    type: 'product',
    section: 'other',
    sectionOverride: null,
    product: { ...MILK, ...product },
  };
}

const TEXT_ITEM: ListItem = {
  id: 'item-2',
  position: 0,
  quantity: 1,
  checked: false,
  type: 'text',
  text: 'pan',
  section: 'other',
  sectionOverride: null,
};

function LocationProbe() {
  return <span data-testid="location">{useLocation().pathname}</span>;
}

interface RowHandlers {
  onRemove?: () => void;
  onSectionChange?: (section: SectionId | null) => void;
}

/** The row links to the product page and its menu reads the window size, so it needs a router and a viewport. */
function renderRow(item: ListItem, { onRemove, onSectionChange }: RowHandlers = {}) {
  const ui: ReactElement = (
    <ViewportContext value={new FakeViewport(false)}>
      <MemoryRouter>
        <ul>
          <ListItemRow
            item={item}
            supermarketName="Mercadona"
            onCheckedChange={() => undefined}
            onRemove={onRemove ?? vi.fn()}
            onSectionChange={onSectionChange ?? vi.fn()}
          />
        </ul>
        <LocationProbe />
      </MemoryRouter>
    </ViewportContext>
  );
  return renderWithoutRouter(ui);
}

/** The image is hidden from assistive technology (the name link already serves it, PD-97). */
function image(name: string) {
  return screen.getByRole('img', { name, hidden: true });
}

describe('ListItemRow', () => {
  it('shows the image of a product item (PD-97)', () => {
    renderRow(aProductItem());

    expect(image('Foto de Leche entera')).toHaveAttribute('src', 'https://img.example/leche.jpg');
    expect(image('Foto de Leche entera')).toHaveClass('size-12');
  });

  it('shows the placeholder for a product without an image (PD-97)', () => {
    renderRow(aProductItem({ imageUrl: null }));

    expect(image(es.catalog.product.noImage)).toHaveClass('size-12');
  });

  it('links the image to the product page, out of the tab order and hidden from assistive technology (PD-48, PD-97)', () => {
    renderRow(aProductItem());

    const imageLink = image('Foto de Leche entera').closest('a');
    expect(imageLink).toHaveAttribute('href', '/product/product-milk');
    expect(imageLink).toHaveAttribute('tabindex', '-1');
    expect(imageLink).toHaveAttribute('aria-hidden', 'true');
    // Only the name link is announced.
    expect(screen.getAllByRole('link')).toHaveLength(1);
    expect(screen.getByRole('link', { name: 'Leche entera' })).toBeInTheDocument();
  });

  it('shows the placeholder without a link for a product the catalog no longer knows (PD-97)', () => {
    renderRow({ ...aProductItem(), product: UNKNOWN });

    expect(image(es.catalog.product.noImage).closest('a')).toBeNull();
    expect(screen.queryAllByRole('link', { hidden: true })).toHaveLength(0);
  });

  it('shows no image or placeholder for a free-text item (PD-97)', () => {
    renderRow(TEXT_ITEM);

    expect(screen.queryByRole('img', { hidden: true })).not.toBeInTheDocument();
  });

  it('fades the image of a checked item (PD-97)', () => {
    renderRow(aProductItem({}, true));

    expect(image('Foto de Leche entera')).toHaveClass('opacity-50');
  });

  it('keeps the image of an unavailable product unfaded, next to "No disponible" (PD-22, PD-97)', () => {
    renderRow(aProductItem({ available: false }));

    expect(image('Foto de Leche entera')).not.toHaveClass('opacity-50');
    expect(screen.getByText(es.lists.item.unavailable)).toBeInTheDocument();
  });

  it('shows the name, quantity and price, with brand and supermarket in a secondary line (PD-159)', () => {
    renderRow(aProductItem({}, false, 2));

    const row = screen.getByRole('listitem');
    expect(within(row).getByRole('link', { name: 'Leche entera' })).toBeVisible();
    expect(within(row).getByText('× 2')).toBeVisible();
    expect(within(row).getByText(asShown(formatPrice(125)))).toBeVisible();
    expect(within(row).getByText('Hacendado · Mercadona')).toBeVisible();
  });

  it('has no inline section select (PD-159)', () => {
    renderRow(aProductItem());

    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });

  it('gives the checkbox a touch target of 44 px (PD-158)', () => {
    renderRow(aProductItem());

    expect(screen.getByRole('checkbox', { name: 'Leche entera' }).closest('label')).toHaveClass(
      'size-11',
    );
  });

  describe('row menu (PD-159)', () => {
    const trigger = (name = 'Leche entera') =>
      screen.getByRole('button', { name: es.lists.item.menu.replace('{{name}}', name) });

    it('is a "⋯" button that opens the actions of the item', async () => {
      renderRow(aProductItem());

      await userEvent.click(trigger());

      expect(screen.getAllByRole('menuitem').map((item) => item.textContent)).toEqual([
        es.lists.item.changeSection,
        es.lists.item.viewProduct,
        es.lists.item.removeFromList,
      ]);
    });

    it('removes the item', async () => {
      const onRemove = vi.fn();
      renderRow(aProductItem(), { onRemove });

      await userEvent.click(trigger());
      await userEvent.click(screen.getByRole('menuitem', { name: es.lists.item.removeFromList }));

      expect(onRemove).toHaveBeenCalledOnce();
      expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    });

    it('opens the product page', async () => {
      renderRow(aProductItem());

      await userEvent.click(trigger());
      await userEvent.click(screen.getByRole('menuitem', { name: es.lists.item.viewProduct }));

      expect(screen.getByTestId('location')).toHaveTextContent('/product/product-milk');
    });

    it('offers no "Ver producto" for a free-text item or a product the catalog no longer knows', async () => {
      const { unmount } = renderRow(TEXT_ITEM);
      await userEvent.click(trigger('pan'));
      expect(screen.queryByRole('menuitem', { name: es.lists.item.viewProduct })).toBeNull();
      unmount();

      renderRow({ ...aProductItem(), product: UNKNOWN });
      await userEvent.click(trigger(es.lists.item.unknownProduct));
      expect(screen.queryByRole('menuitem', { name: es.lists.item.viewProduct })).toBeNull();
    });

    it('offers no section change for a checked item', async () => {
      renderRow(aProductItem({}, true));

      await userEvent.click(trigger());

      expect(screen.queryByRole('menuitem', { name: es.lists.item.changeSection })).toBeNull();
    });

    it('moves between the actions with the arrow keys and closes with Escape, back to its button', async () => {
      renderRow(aProductItem());

      trigger().focus();
      await userEvent.keyboard('{Enter}');
      expect(screen.getByRole('menuitem', { name: es.lists.item.changeSection })).toHaveFocus();
      await userEvent.keyboard('{ArrowDown}');
      expect(screen.getByRole('menuitem', { name: es.lists.item.viewProduct })).toHaveFocus();
      await userEvent.keyboard('{Escape}');

      expect(screen.queryByRole('menu')).not.toBeInTheDocument();
      expect(trigger()).toHaveFocus();
    });
  });

  describe('section choice (PD-92)', () => {
    const sectionNames = Object.values(es.lists.sections);
    const openSections = async (name: string) => {
      await userEvent.click(
        screen.getByRole('button', { name: es.lists.item.menu.replace('{{name}}', name) }),
      );
      await userEvent.click(screen.getByRole('menuitem', { name: es.lists.item.changeSection }));
    };
    const choices = () => screen.getAllByRole('menuitemradio').map((item) => item.textContent);

    it('offers the thirteen sections for a free-text item, with its current one checked', async () => {
      renderRow({ ...TEXT_ITEM, section: 'bakery', sectionOverride: 'bakery' });

      await openSections('pan');

      expect(choices()).toEqual(sectionNames);
      expect(screen.getByRole('menuitemradio', { name: es.lists.sections.bakery })).toBeChecked();
    });

    it('checks "Otros" for a free-text item without a choice', async () => {
      renderRow(TEXT_ITEM);

      await openSections('pan');

      expect(screen.getByRole('menuitemradio', { name: es.lists.sections.other })).toBeChecked();
    });

    it('offers "Automática (<catalog section>)" first for a product, checked while it follows the catalog', async () => {
      renderRow(aProductItem({ section: 'dairy-and-eggs' }));

      await openSections('Leche entera');

      const automatic = es.lists.item.automaticSection.replace(
        '{{section}}',
        es.lists.sections['dairy-and-eggs'],
      );
      expect(choices()).toEqual([automatic, ...sectionNames]);
      expect(screen.getByRole('menuitemradio', { name: automatic })).toBeChecked();
    });

    it('checks the section chosen by hand on a product', async () => {
      renderRow({ ...aProductItem(), section: 'drinks', sectionOverride: 'drinks' });

      await openSections('Leche entera');

      expect(screen.getByRole('menuitemradio', { name: es.lists.sections.drinks })).toBeChecked();
    });

    it('emits the chosen section, and null for "Automática", closing the menu', async () => {
      const onSectionChange = vi.fn();
      const item = { ...aProductItem(), section: 'drinks', sectionOverride: 'drinks' } as const;
      renderRow(item, { onSectionChange });

      await openSections('Leche entera');
      await userEvent.click(screen.getByRole('menuitemradio', { name: es.lists.sections.bakery }));
      expect(screen.queryByRole('menu')).not.toBeInTheDocument();
      await openSections('Leche entera');
      await userEvent.click(screen.getByRole('menuitemradio', { name: /Automática/u }));

      expect(onSectionChange.mock.calls).toEqual([['bakery'], [null]]);
    });

    it('emits null when a free-text item goes back to "Otros", its default', async () => {
      const onSectionChange = vi.fn();
      renderRow(
        { ...TEXT_ITEM, section: 'bakery', sectionOverride: 'bakery' },
        { onSectionChange },
      );

      await openSections('pan');
      await userEvent.click(screen.getByRole('menuitemradio', { name: es.lists.sections.other }));

      expect(onSectionChange).toHaveBeenCalledWith(null);
    });

    it('goes back to the actions', async () => {
      renderRow(aProductItem());

      await openSections('Leche entera');
      await userEvent.click(screen.getByRole('menuitem', { name: es.lists.item.back }));

      expect(screen.getByRole('menuitem', { name: es.lists.item.changeSection })).toBeVisible();
    });
  });
});

function asShown(text: string): string {
  return text.replace(/\s/gu, ' ');
}
