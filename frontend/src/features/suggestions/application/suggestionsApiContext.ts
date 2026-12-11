import { createContext, useContext } from 'react';

import type { SuggestionsApi } from './SuggestionsApi';

/** Injects the SuggestionsApi adapter; the app provides the API client, tests a fake. */
export const SuggestionsApiContext = createContext<SuggestionsApi | null>(null);

export function useSuggestionsApi(): SuggestionsApi {
  const api = useContext(SuggestionsApiContext);
  if (api === null) {
    throw new Error('useSuggestionsApi must be used inside a SuggestionsApiContext provider.');
  }
  return api;
}
