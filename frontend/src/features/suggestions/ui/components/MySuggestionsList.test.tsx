import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import type { MySuggestion } from '../../domain/suggestion';
import { MySuggestionsList } from './MySuggestionsList';

const copy = es.suggestions;

const feature: MySuggestion = {
  id: 's2',
  title: '[Feature]: Compartir por WhatsApp',
  type: 'feature',
  createdAt: new Date('2026-12-11T10:00:00Z'),
  issueNumber: 2,
  issueUrl: 'https://github.com/acme/market/issues/2',
  status: 'open',
  rewriteStatus: 'rewritten',
};

const untyped: MySuggestion = {
  ...feature,
  id: 's1',
  title: 'Algo raro en el ticket',
  type: null,
  createdAt: new Date('2026-12-01T10:00:00Z'),
  issueNumber: 1,
  issueUrl: 'https://github.com/acme/market/issues/1',
  status: 'closed',
};

function rows() {
  return within(screen.getByRole('list', { name: copy.mine.title })).getAllByRole('listitem');
}

describe('MySuggestionsList', () => {
  it('lists the suggestions in the order given, each linking to its issue (PD-211)', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature, untyped]} />);

    const [first, second] = rows();
    expect(
      screen.getByRole('link', {
        name: copy.mine.openIssue.replace('{{title}}', feature.title),
      }),
    ).toHaveAttribute('href', feature.issueUrl);
    expect(first).toHaveTextContent(feature.title);
    expect(second).toHaveTextContent(untyped.title);
  });

  it('shows the type, or "Sin tipo"', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature, untyped]} />);

    const [first, second] = rows();
    expect(first).toHaveTextContent(copy.form.types.feature);
    expect(second).toHaveTextContent(copy.noType);
  });

  it('shows the date', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature]} />);

    expect(rows()[0]).toHaveTextContent('11/12/2026');
  });

  it('marks an open issue as Activa and a closed one as Cerrada (PD-204)', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature, untyped]} />);

    const [first, second] = rows();
    expect(first).toHaveTextContent(copy.statuses.open);
    expect(second).toHaveTextContent(copy.statuses.closed);
  });

  it('shows no status when GitHub did not say (PD-211)', () => {
    renderWithProviders(<MySuggestionsList suggestions={[{ ...feature, status: 'unknown' }]} />);

    expect(rows()[0]).not.toHaveTextContent(copy.statuses.open);
    expect(rows()[0]).not.toHaveTextContent(copy.statuses.closed);
  });

  it('says when there are none yet', () => {
    renderWithProviders(<MySuggestionsList suggestions={[]} />);

    expect(screen.getByText(copy.mine.empty)).toBeInTheDocument();
    expect(screen.queryByRole('list')).not.toBeInTheDocument();
  });
});
