import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { renderWithProviders } from '@/test/render';

import { SuggestionForm } from './SuggestionForm';

const copy = es.suggestions.form;

function renderForm(props: Partial<Parameters<typeof SuggestionForm>[0]> = {}) {
  const handlers = { onTextChange: vi.fn(), onTypeChange: vi.fn(), onSubmit: vi.fn() };
  renderWithProviders(
    <SuggestionForm
      text=""
      type={null}
      error={null}
      sentIssueUrl={null}
      pending={false}
      {...handlers}
      {...props}
    />,
  );
  return handlers;
}

describe('SuggestionForm', () => {
  it('reports what the user types', async () => {
    const { onTextChange } = renderForm();

    await userEvent.type(screen.getByRole('textbox', { name: copy.text }), 'Q');

    expect(onTextChange).toHaveBeenCalledWith('Q');
  });

  it('counts the characters out of 5000 and takes no more (PD-217)', () => {
    renderForm({ text: 'Quiero 👍' });

    expect(screen.getByText('8 / 5000')).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: copy.text })).toHaveAttribute('maxLength', '5000');
  });

  it('disables "Enviar" with the hint while the text is shorter than 10 characters (PD-217)', () => {
    renderForm({ text: '  123456789  ' });

    expect(screen.getByRole('button', { name: copy.submit })).toBeDisabled();
    expect(screen.getByText(copy.tooShort)).toBeInTheDocument();
  });

  it('sends a text of at least 10 characters', async () => {
    const { onSubmit } = renderForm({ text: '1234567890' });

    expect(screen.queryByText(copy.tooShort)).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: copy.submit }));

    expect(onSubmit).toHaveBeenCalledOnce();
  });

  it('lets the AI decide the type by default, or takes a chosen one', async () => {
    const { onTypeChange } = renderForm();
    const select = screen.getByRole('combobox', { name: copy.type });

    expect(select).toHaveDisplayValue(copy.types.ai);
    expect(screen.getAllByRole('option').map((option) => option.textContent)).toEqual([
      copy.types.ai,
      copy.types.feature,
      copy.types.change,
      copy.types.bug,
    ]);

    await userEvent.selectOptions(select, copy.types.bug);
    expect(onTypeChange).toHaveBeenLastCalledWith('bug');
  });

  it('goes back to the AI choice', async () => {
    const { onTypeChange } = renderForm({ type: 'change' });

    await userEvent.selectOptions(screen.getByRole('combobox', { name: copy.type }), copy.types.ai);

    expect(onTypeChange).toHaveBeenLastCalledWith(null);
  });

  it('disables "Enviar" while sending', () => {
    renderForm({ text: '1234567890', pending: true });

    expect(screen.getByRole('button', { name: copy.submit })).toBeDisabled();
  });

  it('shows the error of a failed send (PD-208)', () => {
    renderForm({ text: '1234567890', error: 'Falló' });

    expect(screen.getByRole('alert')).toHaveTextContent('Falló');
  });

  it('confirms a sent suggestion with a link to its issue (PD-216)', () => {
    renderForm({ sentIssueUrl: 'https://github.com/acme/market/issues/9' });

    expect(screen.getByRole('status')).toHaveTextContent(copy.sent);
    expect(screen.getByRole('link', { name: copy.seeIssue })).toHaveAttribute(
      'href',
      'https://github.com/acme/market/issues/9',
    );
  });

  it('shows the voice note controls it is given', () => {
    renderWithProviders(
      <SuggestionForm
        text=""
        type={null}
        error={null}
        sentIssueUrl={null}
        pending={false}
        voiceNote={<button type="button">Grabar</button>}
        onTextChange={vi.fn()}
        onTypeChange={vi.fn()}
        onSubmit={vi.fn()}
      />,
    );

    expect(screen.getByRole('button', { name: 'Grabar' })).toBeInTheDocument();
  });
});
