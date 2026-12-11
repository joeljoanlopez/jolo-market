import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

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

const failed: MySuggestion = { ...feature, id: 's3', rewriteStatus: 'failed' };

function renderRewrite(
  suggestions: MySuggestion[],
  { issueRewrite = true, retrying = [] as string[], onRetry = vi.fn() } = {},
) {
  renderWithProviders(
    <MySuggestionsList
      suggestions={suggestions}
      issueRewrite={issueRewrite}
      retrying={retrying}
      onRetry={onRetry}
    />,
  );
  return onRetry;
}

const noRewrite = { issueRewrite: false, retrying: [], onRetry: () => undefined };

function rows() {
  return within(screen.getByRole('list', { name: copy.mine.title })).getAllByRole('listitem');
}

describe('MySuggestionsList', () => {
  it('lists the suggestions in the order given, each linking to its issue (PD-211)', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature, untyped]} {...noRewrite} />);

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
    renderWithProviders(<MySuggestionsList suggestions={[feature, untyped]} {...noRewrite} />);

    const [first, second] = rows();
    expect(first).toHaveTextContent(copy.form.types.feature);
    expect(second).toHaveTextContent(copy.noType);
  });

  it('shows the date', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature]} {...noRewrite} />);

    expect(rows()[0]).toHaveTextContent('11/12/2026');
  });

  it('marks an open issue as Activa and a closed one as Cerrada (PD-204)', () => {
    renderWithProviders(<MySuggestionsList suggestions={[feature, untyped]} {...noRewrite} />);

    const [first, second] = rows();
    expect(first).toHaveTextContent(copy.statuses.open);
    expect(second).toHaveTextContent(copy.statuses.closed);
  });

  it('shows no status when GitHub did not say (PD-211)', () => {
    renderWithProviders(
      <MySuggestionsList suggestions={[{ ...feature, status: 'unknown' }]} {...noRewrite} />,
    );

    expect(rows()[0]).not.toHaveTextContent(copy.statuses.open);
    expect(rows()[0]).not.toHaveTextContent(copy.statuses.closed);
  });

  it('says when there are none yet', () => {
    renderWithProviders(<MySuggestionsList suggestions={[]} {...noRewrite} />);

    expect(screen.getByText(copy.mine.empty)).toBeInTheDocument();
    expect(screen.queryByRole('list')).not.toBeInTheDocument();
  });

  it('offers "Reintentar" on an active suggestion whose rewrite failed (PD-226)', async () => {
    const onRetry = renderRewrite([failed]);

    const [first] = rows();
    if (first === undefined) {
      throw new Error('No suggestion listed.');
    }
    await userEvent.click(
      within(first).getByRole('button', { name: es.suggestions.rewrite.retry }),
    );

    expect(onRetry).toHaveBeenCalledWith('s3');
  });

  it('offers no retry on a closed, unknown or rewritten suggestion', () => {
    renderRewrite([
      { ...failed, id: 'a', status: 'closed' },
      { ...failed, id: 'b', status: 'unknown' },
      { ...failed, id: 'c', rewriteStatus: 'rewritten' },
    ]);

    expect(
      screen.queryByRole('button', { name: es.suggestions.rewrite.retry }),
    ).not.toBeInTheDocument();
  });

  it('shows "Reescribiendo…" instead of the button while rewriting', () => {
    renderRewrite([{ ...failed, rewriteStatus: 'rewriting' }]);

    expect(rows()[0]).toHaveTextContent(es.suggestions.rewrite.rewriting);
    expect(
      screen.queryByRole('button', { name: es.suggestions.rewrite.retry }),
    ).not.toBeInTheDocument();
  });

  it('shows "Reescribiendo…" at once while the retry is being sent', () => {
    renderRewrite([failed], { retrying: ['s3'] });

    expect(rows()[0]).toHaveTextContent(es.suggestions.rewrite.rewriting);
    expect(
      screen.queryByRole('button', { name: es.suggestions.rewrite.retry }),
    ).not.toBeInTheDocument();
  });

  it('shows neither without the issue AI (PD-227)', () => {
    renderRewrite([failed, { ...failed, id: 's4', rewriteStatus: 'rewriting' }], {
      issueRewrite: false,
    });

    expect(
      screen.queryByRole('button', { name: es.suggestions.rewrite.retry }),
    ).not.toBeInTheDocument();
    expect(screen.queryByText(es.suggestions.rewrite.rewriting)).not.toBeInTheDocument();
  });
});
