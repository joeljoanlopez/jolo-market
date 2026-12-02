import { fireEvent, screen } from '@testing-library/react';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders as renderWithoutRouter } from '@/test/render';

import { formatPrice } from '../../domain/format';
import { ProductCard } from './ProductCard';
import { aProduct, asShown } from './testProduct';

/** The product name links to its page, so the card needs a router. */
function renderWithProviders(ui: ReactElement) {
  return renderWithoutRouter(<MemoryRouter>{ui}</MemoryRouter>);
}

describe('ProductCard', () => {
  it('links the product name to the product page (PD-48)', () => {
    renderWithProviders(<ProductCard product={aProduct({ id: 'p1' })} />);

    expect(screen.getByRole('link', { name: 'Leche entera' })).toHaveAttribute(
      'href',
      '/product/p1',
    );
  });

  it('shows the product with its supermarket, packaging and prices', () => {
    renderWithProviders(<ProductCard product={aProduct()} />);

    expect(screen.getByRole('heading', { name: 'Leche entera' })).toBeInTheDocument();
    expect(screen.getByText('Hacendado')).toBeInTheDocument();
    expect(screen.getByText('Mercadona')).toBeInTheDocument();
    expect(screen.getByText('1,5 L')).toBeInTheDocument();
    expect(screen.getByText(asShown(formatPrice(125)))).toBeInTheDocument();
    expect(screen.getByText(asShown(`${formatPrice(83)}/L`))).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Foto de Leche entera' })).toHaveAttribute(
      'src',
      'https://img.example/leche.jpg',
    );
  });

  it('shows placeholders for a missing image, brand and packaging', () => {
    renderWithProviders(
      <ProductCard product={aProduct({ imageUrl: null, brand: null, packaging: null })} />,
    );

    expect(screen.getByRole('img', { name: es.catalog.product.noImage })).toBeInTheDocument();
    expect(screen.queryByText('Hacendado')).not.toBeInTheDocument();
    expect(screen.getByText(es.catalog.product.noPackaging)).toBeInTheDocument();
  });

  it('falls back to the placeholder when the image fails to load (PD-98)', () => {
    renderWithProviders(<ProductCard product={aProduct()} />);

    fireEvent.error(screen.getByRole('img', { name: 'Foto de Leche entera' }));

    expect(screen.getByRole('img', { name: es.catalog.product.noImage })).toBeInTheDocument();
  });

  it('highlights the price when it is the cheapest', () => {
    renderWithProviders(<ProductCard product={aProduct()} highlighted />);

    expect(screen.getByText(es.catalog.product.cheapest)).toBeInTheDocument();
  });

  it('frames the cheapest card with a border of its own (PD-33)', () => {
    const { rerender } = renderWithProviders(<ProductCard product={aProduct()} highlighted />);
    expect(screen.getByRole('article')).toHaveClass('border-2', 'border-primary');

    rerender(
      <MemoryRouter>
        <ProductCard product={aProduct()} />
      </MemoryRouter>,
    );
    expect(screen.getByRole('article')).not.toHaveClass('border-primary');
  });

  it('puts the price first with more weight than the rest of the card', () => {
    renderWithProviders(<ProductCard product={aProduct()} />);

    expect(screen.getByText(asShown(formatPrice(125)))).toHaveClass('text-2xl', 'font-bold');
  });
});
