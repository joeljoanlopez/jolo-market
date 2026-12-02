import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ShoppingBasket } from 'lucide-react';
import { describe, expect, it, vi } from 'vitest';

import { EmptyState } from './EmptyState';

describe('EmptyState', () => {
  it('shows its title and a decorative icon', () => {
    const { container } = render(<EmptyState icon={ShoppingBasket} title="Sin listas" />);

    expect(screen.getByRole('heading', { name: 'Sin listas' })).toBeInTheDocument();
    expect(container.querySelector('svg')).toHaveAttribute('aria-hidden', 'true');
  });

  it('shows the description when there is one', () => {
    render(<EmptyState icon={ShoppingBasket} title="Sin listas" description="Crea la primera." />);

    expect(screen.getByText('Crea la primera.')).toBeInTheDocument();
  });

  it('shows no action unless one is given', () => {
    render(<EmptyState icon={ShoppingBasket} title="Sin listas" />);

    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('renders the action and fires its handler', async () => {
    const onClick = vi.fn();
    render(
      <EmptyState
        icon={ShoppingBasket}
        title="Sin listas"
        action={{ label: 'Crear mi primera lista', onClick }}
      />,
    );

    await userEvent.click(screen.getByRole('button', { name: 'Crear mi primera lista' }));

    expect(onClick).toHaveBeenCalledOnce();
  });
});
