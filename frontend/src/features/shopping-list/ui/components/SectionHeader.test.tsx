import { screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import { SectionHeader } from './SectionHeader';

describe('SectionHeader', () => {
  it('shows the Spanish name of the section as a heading, next to its item count (PD-93)', () => {
    renderWithProviders(<SectionHeader section="dairy-and-eggs" count={3} />);

    expect(
      screen.getByRole('heading', { level: 2, name: es.lists.sections['dairy-and-eggs'] }),
    ).toBeInTheDocument();
    expect(screen.getByText('3')).toBeVisible();
  });
});
