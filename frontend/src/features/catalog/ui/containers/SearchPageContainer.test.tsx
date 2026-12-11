import { QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ComponentProps } from 'react';
import { I18nextProvider } from 'react-i18next';
import { createMemoryRouter, RouterProvider } from 'react-router';
import { beforeEach, describe, expect, it } from 'vitest';

import { ServerError } from '@/shared/http/errors';
import es from '@/shared/i18n/locales/es.json';
import { FakeProductCatalog } from '@/test/FakeProductCatalog';
import { testI18n } from '@/test/i18n';
import { createTestQueryClient } from '@/test/render';

import { ProductCatalogContext } from '../../application/productCatalogContext';
import type { ProductSearchPage } from '../../domain/product';
import { aProduct } from '../components/testProduct';
import { SearchPageContainer } from './SearchPageContainer';

function resultsPage(page: number, overrides: Partial<ProductSearchPage> = {}): ProductSearchPage {
  return {
    items: [
      aProduct({
        id: `${String(page)}a`,
        name: `Leche ${String(page)}A`,
        unitPrice: { cents: 70, unit: 'l' },
      }),
      aProduct({
        id: `${String(page)}b`,
        name: `Leche ${String(page)}B`,
        unitPrice: { cents: 83, unit: 'l' },
      }),
    ],
    page,
    perPage: 2,
    total: 5,
    cheapestUnitPriceCents: { l: 70 },
    approximate: false,
    ...overrides,
  };
}

let catalog: FakeProductCatalog;

beforeEach(() => {
  catalog = new FakeProductCatalog();
  catalog.supermarkets = [
    { id: 'mercadona', name: 'Mercadona' },
    { id: 'aldi', name: 'Aldi' },
  ];
  catalog.respond = (params) => Promise.resolve(resultsPage(params.page ?? 1));
});

function renderAt(url: string, props: ComponentProps<typeof SearchPageContainer> = {}) {
  const router = createMemoryRouter(
    [{ path: '/search', element: <SearchPageContainer {...props} /> }],
    { initialEntries: [url] },
  );
  render(
    <QueryClientProvider client={createTestQueryClient()}>
      <I18nextProvider i18n={testI18n}>
        <ProductCatalogContext value={catalog}>
          <RouterProvider router={router} />
        </ProductCatalogContext>
      </I18nextProvider>
    </QueryClientProvider>,
  );
  return router;
}

function searchBox(): HTMLElement {
  return screen.getByRole('searchbox', { name: es.catalog.search.label });
}

function chip(name: string): HTMLElement {
  return within(screen.getByRole('group', { name: es.catalog.search.supermarket })).getByRole(
    'button',
    { name },
  );
}

async function results(): Promise<string[]> {
  const list = await screen.findByRole('list', { name: es.catalog.search.results });
  return within(list)
    .getAllByRole('heading')
    .map((heading) => heading.textContent);
}

function urlOf(router: ReturnType<typeof renderAt>): string {
  return router.state.location.search;
}

describe('SearchPageContainer', () => {
  it('asks for at least 2 characters before searching', () => {
    renderAt('/search');

    expect(
      screen.getByRole('heading', { level: 1, name: es.catalog.search.title }),
    ).toBeInTheDocument();
    expect(screen.getByText(es.catalog.search.idle)).toBeInTheDocument();
    expect(catalog.searches).toEqual([]);
  });

  it('searches the text of the URL and shows the total and the results', async () => {
    renderAt('/search?q=leche');

    expect(screen.getByText(es.catalog.search.loading)).toBeInTheDocument();
    expect(await results()).toEqual(['Leche 1A', 'Leche 1B']);
    expect(screen.getByText('5 resultados')).toBeInTheDocument();
    expect(searchBox()).toHaveValue('leche');
    expect(catalog.searches).toEqual([{ q: 'leche' }]);
  });

  it('highlights the cheapest unit price of the query', async () => {
    renderAt('/search?q=leche');

    const items = within(
      await screen.findByRole('list', { name: es.catalog.search.results }),
    ).getAllByRole('listitem');
    expect(
      items.map((item) => within(item).queryByText(es.catalog.product.cheapest) !== null),
    ).toEqual([true, false]);
  });

  it('announces approximate results above them (PD-104)', async () => {
    catalog.respond = () => Promise.resolve(resultsPage(1, { approximate: true }));
    renderAt('/search?q=lece');

    const notice = await screen.findByText(
      'No hay resultados para «lece». Mostrando resultados parecidos.',
    );
    expect(await results()).toEqual(['Leche 1A', 'Leche 1B']);
    expect(
      notice.compareDocumentPosition(screen.getByRole('list', { name: es.catalog.search.results })),
    ).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
  });

  it('shows no notice with exact results', async () => {
    renderAt('/search?q=leche');

    await results();
    expect(screen.queryByText(/Mostrando resultados parecidos/)).not.toBeInTheDocument();
  });

  it('says when nothing matches', async () => {
    catalog.respond = () => Promise.resolve(resultsPage(1, { items: [], total: 0 }));
    renderAt('/search?q=xyz');

    expect(await screen.findByText('No hay resultados para «xyz».')).toBeInTheDocument();
  });

  it('shows an error that can be retried', async () => {
    catalog.respond = () => Promise.reject(new Error('boom'));
    renderAt('/search?q=leche');

    expect(await screen.findByText(es.catalog.search.error)).toBeInTheDocument();
    catalog.respond = (params) => Promise.resolve(resultsPage(params.page ?? 1));
    await userEvent.click(screen.getByRole('button', { name: es.catalog.search.retry }));

    expect(await results()).toEqual(['Leche 1A', 'Leche 1B']);
  });

  it('shows the same error with a retry when search is unavailable (503, PD-105)', async () => {
    catalog.respond = () =>
      Promise.reject(
        new ServerError({ type: 'about:blank', title: 'Service Unavailable', status: 503 }),
      );
    renderAt('/search?q=leche');

    expect(await screen.findByText(es.catalog.search.error)).toBeInTheDocument();
    catalog.respond = (params) => Promise.resolve(resultsPage(params.page ?? 1));
    await userEvent.click(screen.getByRole('button', { name: es.catalog.search.retry }));

    expect(await results()).toEqual(['Leche 1A', 'Leche 1B']);
  });

  it('puts the typed text in the URL and goes back to the first page', async () => {
    const router = renderAt('/search?q=leche&page=2');
    await results();

    await userEvent.type(searchBox(), 's');

    expect(urlOf(router)).toBe('?q=leches');
    await waitFor(() => {
      expect(catalog.searches.at(-1)).toEqual({ q: 'leches' });
    });
  });

  it('goes idle as soon as the box is cleared', async () => {
    const router = renderAt('/search?q=leche');
    await results();

    await userEvent.clear(searchBox());

    expect(screen.getByText(es.catalog.search.idle)).toBeInTheDocument();
    expect(urlOf(router)).toBe('');
  });

  it('filters by supermarket from the first page, and "all" removes the filter', async () => {
    const router = renderAt('/search?q=leche&page=2');
    await results();

    await userEvent.click(chip('Aldi'));
    expect(urlOf(router)).toBe('?q=leche&supermarket=aldi');
    expect(await results()).toEqual(['Leche 1A', 'Leche 1B']);
    expect(catalog.searches.at(-1)).toEqual({ q: 'leche', supermarket: 'aldi' });

    await userEvent.click(chip(es.catalog.search.allSupermarkets));
    expect(urlOf(router)).toBe('?q=leche');
  });

  it('puts the filters in a column beside the results from md up, and stacks them on a phone (PD-156)', async () => {
    renderAt('/search?q=leche');
    await results();

    const filters = screen.getByRole('complementary', { name: es.catalog.search.filters });
    expect(
      within(filters).getByRole('group', { name: es.catalog.search.supermarket }),
    ).toBeInTheDocument();
    expect(filters.parentElement).toHaveClass('flex-col', 'md:flex-row');
  });

  it('shows the results in one column on a phone and in three from md up (PD-156)', async () => {
    renderAt('/search?q=leche');

    expect(await screen.findByRole('list', { name: es.catalog.search.results })).toHaveClass(
      'grid-cols-1',
      'md:grid-cols-3',
    );
  });

  it('reads the filter from the URL', async () => {
    renderAt('/search?q=leche&supermarket=aldi');

    await results();
    expect(chip('Aldi')).toHaveAttribute('aria-pressed', 'true');
    expect(catalog.searches).toEqual([{ q: 'leche', supermarket: 'aldi' }]);
  });

  it('moves between pages and keeps the current page on screen while the next loads', async () => {
    const router = renderAt('/search?q=leche');
    await results();
    let resolveNext: (page: ProductSearchPage) => void = () => undefined;
    catalog.respond = () =>
      new Promise((resolve) => {
        resolveNext = resolve;
      });

    await userEvent.click(screen.getByRole('button', { name: es.catalog.search.next }));

    expect(urlOf(router)).toBe('?q=leche&page=2');
    expect(await results()).toEqual(['Leche 1A', 'Leche 1B']);
    expect(screen.getByText('Página 1 de 3')).toBeInTheDocument();
    act(() => {
      resolveNext(resultsPage(2));
    });
    expect(await screen.findByText('Leche 2A')).toBeInTheDocument();
    expect(screen.getByText('Página 2 de 3')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: es.catalog.search.previous }));
    expect(urlOf(router)).toBe('?q=leche');
  });

  it('restores the text of the URL when going back', async () => {
    const router = renderAt('/search?q=leche');
    await results();
    await userEvent.click(chip('Aldi'));
    await userEvent.type(searchBox(), 's');

    await act(() => router.navigate(-1));

    expect(urlOf(router)).toBe('?q=leche');
    expect(searchBox()).toHaveValue('leche');
    expect(chip(es.catalog.search.allSupermarkets)).toHaveAttribute('aria-pressed', 'true');
  });

  describe('with a list to add to (PD-82)', () => {
    it('keeps the list when typing, filtering and paging', async () => {
      const router = renderAt('/search?q=leche&list=l1');
      await results();

      await userEvent.type(searchBox(), 's');
      expect(urlOf(router)).toBe('?q=leches&list=l1');

      await userEvent.click(chip('Aldi'));
      expect(urlOf(router)).toBe('?q=leches&supermarket=aldi&list=l1');

      await userEvent.click(await screen.findByRole('button', { name: es.catalog.search.next }));
      expect(urlOf(router)).toBe('?q=leches&supermarket=aldi&page=2&list=l1');
    });

    it('hands the list to the actions of each result and to the list link', async () => {
      renderAt('/search?q=leche&list=l1', {
        renderProductActions: (product, listId) => (
          <span>{`${product.id} → ${listId ?? '-'}`}</span>
        ),
        renderListLink: (listId) => <a href={`/lists/${listId}`}>back</a>,
      });

      expect(await screen.findByText('1a → l1')).toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'back' })).toHaveAttribute('href', '/lists/l1');
    });

    it('shows no list link without a list', async () => {
      renderAt('/search?q=leche', {
        renderProductActions: (product, listId) => (
          <span>{`${product.id} → ${listId ?? '-'}`}</span>
        ),
        renderListLink: () => <a href="/lists/x">back</a>,
      });

      expect(await screen.findByText('1a → -')).toBeInTheDocument();
      expect(screen.queryByRole('link', { name: 'back' })).toBeNull();
    });
  });

  describe('with a recipe to add to (PD-203)', () => {
    it('keeps the recipe, and the list, when typing, filtering and paging', async () => {
      const router = renderAt('/search?q=leche&list=l1&recipe=r1');
      await results();

      await userEvent.type(searchBox(), 's');
      expect(urlOf(router)).toBe('?q=leches&list=l1&recipe=r1');

      await userEvent.click(chip('Aldi'));
      expect(urlOf(router)).toBe('?q=leches&supermarket=aldi&list=l1&recipe=r1');

      await userEvent.click(await screen.findByRole('button', { name: es.catalog.search.next }));
      expect(urlOf(router)).toBe('?q=leches&supermarket=aldi&page=2&list=l1&recipe=r1');
    });

    it('adds the recipe actions next to the other actions of each result, and the recipe link', async () => {
      renderAt('/search?q=leche&list=l1&recipe=r1', {
        renderProductActions: (product, listId) => (
          <span>{`${product.id} → list ${listId ?? '-'}`}</span>
        ),
        renderRecipeActions: (product, recipeId) => (
          <span>{`${product.id} → recipe ${recipeId}`}</span>
        ),
        renderListLink: (listId) => <a href={`/lists/${listId}`}>back to list</a>,
        renderRecipeLink: (recipeId, listId) => (
          <a href={`/recipes/${recipeId}?list=${listId ?? '-'}`}>back to recipe</a>
        ),
      });

      expect(await screen.findByText('1a → list l1')).toBeInTheDocument();
      expect(screen.getByText('1a → recipe r1')).toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'back to list' })).toBeInTheDocument();
      expect(screen.getByRole('link', { name: 'back to recipe' })).toHaveAttribute(
        'href',
        '/recipes/r1?list=l1',
      );
    });

    it('shows no recipe action nor link without a recipe', async () => {
      renderAt('/search?q=leche', {
        renderProductActions: (product) => <span>{`${product.id} → list`}</span>,
        renderRecipeActions: (product) => <span>{`${product.id} → recipe`}</span>,
        renderRecipeLink: () => <a href="/recipes/x">back to recipe</a>,
      });

      expect(await screen.findByText('1a → list')).toBeInTheDocument();
      expect(screen.queryByText('1a → recipe')).toBeNull();
      expect(screen.queryByRole('link', { name: 'back to recipe' })).toBeNull();
    });
  });
});
