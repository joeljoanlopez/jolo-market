import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import { Textarea } from './Textarea';

describe('Textarea', () => {
  it('renders a multi-line text box that accepts typing', async () => {
    render(<Textarea aria-label="Sugerencia" />);

    await userEvent.type(screen.getByRole('textbox', { name: 'Sugerencia' }), 'una{enter}dos');

    expect(screen.getByRole('textbox')).toHaveValue('una\ndos');
  });

  it('is valid by default', () => {
    render(<Textarea aria-label="Sugerencia" />);

    expect(screen.getByRole('textbox')).not.toHaveAttribute('aria-invalid');
    expect(screen.getByRole('textbox')).toHaveClass('border-border');
  });

  it('marks itself invalid for assistive technology and visually', () => {
    render(<Textarea aria-label="Sugerencia" invalid />);

    expect(screen.getByRole('textbox')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByRole('textbox')).toHaveClass('border-danger');
  });
});
