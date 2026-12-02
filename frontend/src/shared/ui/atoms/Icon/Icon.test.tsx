import { render, screen } from '@testing-library/react';
import { Search } from 'lucide-react';
import { describe, expect, it } from 'vitest';

import { Icon } from './Icon';

describe('Icon', () => {
  it('is decorative by default', () => {
    const { container } = render(<Icon icon={Search} />);

    expect(container.querySelector('svg')).toHaveAttribute('aria-hidden', 'true');
  });

  it('is exposed as an image with an accessible name when it has a label', () => {
    render(<Icon icon={Search} label="Buscar" />);

    expect(screen.getByRole('img', { name: 'Buscar' })).toBeInTheDocument();
  });

  it('is not hidden from assistive technology when it has a label', () => {
    render(<Icon icon={Search} label="Buscar" />);

    expect(screen.getByRole('img', { name: 'Buscar' })).not.toHaveAttribute('aria-hidden');
  });

  it.each([
    ['sm', 'size-4'],
    ['md', 'size-5'],
    ['lg', 'size-6'],
  ] as const)('supports the %s size', (size, expectedClass) => {
    const { container } = render(<Icon icon={Search} size={size} />);

    expect(container.querySelector('svg')).toHaveClass(expectedClass);
  });

  it('uses the md size by default', () => {
    const { container } = render(<Icon icon={Search} />);

    expect(container.querySelector('svg')).toHaveClass('size-5');
  });
});
