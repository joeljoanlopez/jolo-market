import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import type { SuggestionIssue } from '../../domain/suggestion';
import { SuggestionIssueList } from './SuggestionIssueList';

const copy = es.suggestions;

const fromApp: SuggestionIssue = {
  number: 9,
  title: '[Bug]: El ticket no se lee',
  type: 'bug',
  status: 'open',
  createdAt: new Date('2026-12-11T10:00:00Z'),
  issueUrl: 'https://github.com/acme/market/issues/9',
  author: 'maria',
  suggestionId: 's9',
  rewriteStatus: 'rewritten',
};

const byHand: SuggestionIssue = {
  ...fromApp,
  number: 3,
  title: 'Idea abierta a mano',
  type: null,
  author: null,
  suggestionId: null,
  rewriteStatus: null,
  issueUrl: 'https://github.com/acme/market/issues/3',
};

function rows() {
  return within(screen.getByRole('list', { name: copy.admin.list })).getAllByRole('listitem');
}

describe('SuggestionIssueList', () => {
  it('shows each issue with its title link, type, status and date (PD-212)', () => {
    renderWithProviders(<SuggestionIssueList issues={[fromApp]} />);

    const [row] = rows();
    expect(row).toHaveTextContent(fromApp.title);
    expect(row).toHaveTextContent(copy.form.types.bug);
    expect(row).toHaveTextContent(copy.statuses.open);
    expect(row).toHaveTextContent('11/12/2026');
    expect(
      screen.getByRole('link', { name: copy.mine.openIssue.replace('{{title}}', fromApp.title) }),
    ).toHaveAttribute('href', fromApp.issueUrl);
  });

  it('shows the author of an issue opened from the app only', () => {
    renderWithProviders(<SuggestionIssueList issues={[fromApp, byHand]} />);

    const [first, second] = rows();
    expect(first).toHaveTextContent('Enviada por maria');
    expect(second).not.toHaveTextContent('Enviada por');
    expect(second).toHaveTextContent(copy.noType);
  });
});
