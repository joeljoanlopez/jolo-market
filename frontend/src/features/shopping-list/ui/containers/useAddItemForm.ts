import { useRef, useState } from 'react';

import {
  useProductSearch,
  type ProductSearchState,
} from '@/features/catalog/application/useProductSearch';
import type { Product } from '@/features/catalog/domain/product';

import {
  NO_HIGHLIGHT,
  highlightAfter,
  suggestionOptions,
  type Highlight,
} from '../../domain/suggestions';
import type { OpenSuggestions } from '../components/AddItemForm';

/**
 * State of the add-item form: the typed text searches the catalog (PD-80), and after an item
 * is added the form is ready for the next one, with the focus still in the field (PD-81).
 * `seeAllHref` builds the "Ver todos los resultados" link, or is `null` for none (PD-82, PD-177).
 * Shared by the add-item field of a list and the ingredient field of a recipe.
 */
export function useAddItemForm(seeAllHref: ((text: string) => string) | null) {
  const textRef = useRef<HTMLInputElement>(null);
  const [text, setText] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [highlighted, setHighlighted] = useState<Highlight>(NO_HIGHLIGHT);
  const [closed, setClosed] = useState(false);
  const search = useProductSearch({ text });
  const suggestions = closed ? null : openSuggestions(search, highlighted, text, seeAllHref);

  return {
    quantity: Number(quantity),
    reset: () => {
      setText('');
      setQuantity('1');
      setHighlighted(NO_HIGHLIGHT);
      setClosed(false);
      textRef.current?.focus();
    },
    form: {
      text,
      quantity,
      suggestions,
      textRef,
      onTextChange: (next: string) => {
        setText(next);
        setHighlighted(highlightAfter(highlighted, { type: 'textChanged' }));
        setClosed(false);
      },
      onQuantityChange: setQuantity,
      onMoveHighlight: (direction: 'next' | 'previous') => {
        setHighlighted(
          highlightAfter(highlighted, {
            type: direction,
            optionCount: suggestions?.search.options.length ?? 0,
          }),
        );
      },
      onCloseSuggestions: () => {
        setClosed(true);
        setHighlighted(NO_HIGHLIGHT);
      },
      onRetrySuggestions: () => {
        if (search.status === 'error') {
          search.retry();
        }
      },
    },
  };
}

function openSuggestions(
  search: ProductSearchState,
  highlighted: Highlight,
  text: string,
  seeAllHref: ((text: string) => string) | null,
): OpenSuggestions | null {
  if (search.status === 'idle') {
    return null;
  }
  const products: Product[] = search.status === 'success' ? search.data.items : [];
  return {
    search: { status: search.status, options: suggestionOptions(products) },
    highlighted,
    seeAllHref: seeAllHref === null ? null : seeAllHref(text.trim()),
  };
}
