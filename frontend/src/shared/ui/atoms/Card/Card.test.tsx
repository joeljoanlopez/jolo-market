import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import { Card } from './Card';

describe('Card', () => {
  it('renders its content', () => {
    render(<Card>Leche</Card>);

    expect(screen.getByText('Leche')).toBeInTheDocument();
  });

  it('is flat by default: a border and no shadow', () => {
    render(<Card>Leche</Card>);

    expect(screen.getByText('Leche')).toHaveClass('border', 'border-border', 'bg-background');
    expect(screen.getByText('Leche')).not.toHaveClass('shadow-md');
  });

  it('elevates with a shadow token instead of a border', () => {
    render(<Card variant="elevated">Leche</Card>);

    expect(screen.getByText('Leche')).toHaveClass('bg-background', 'shadow-md');
    expect(screen.getByText('Leche')).not.toHaveClass('border');
  });

  it('lifts on hover when it is interactive', () => {
    render(<Card variant="interactive">Leche</Card>);

    expect(screen.getByText('Leche')).toHaveClass('shadow-sm', 'hover:shadow-lg');
  });

  it('is focusable when it is an interactive link', async () => {
    render(
      <Card variant="interactive" href="/lists/1">
        Mercado
      </Card>,
    );

    await userEvent.tab();

    expect(screen.getByRole('link', { name: 'Mercado' })).toHaveFocus();
    expect(screen.getByRole('link', { name: 'Mercado' })).toHaveAttribute('href', '/lists/1');
  });

  it('is not focusable when it is not a link', async () => {
    render(<Card variant="interactive">Mercado</Card>);

    await userEvent.tab();

    expect(screen.getByText('Mercado')).not.toHaveFocus();
  });

  it('can render as another element', () => {
    render(<Card as="li">Leche</Card>);

    expect(screen.getByRole('listitem')).toBeInTheDocument();
  });

  it('lets callers add classes', () => {
    render(<Card className="p-4">Leche</Card>);

    expect(screen.getByText('Leche')).toHaveClass('p-4');
  });

  it('names a section card and reports it busy', () => {
    render(
      <Card as="section" aria-labelledby="title" aria-busy>
        <h2 id="title">Historial</h2>
      </Card>,
    );

    const region = screen.getByRole('region', { name: 'Historial' });
    expect(region).toHaveAttribute('aria-busy', 'true');
  });
});
