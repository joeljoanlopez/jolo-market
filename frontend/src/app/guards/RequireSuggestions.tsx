import { Outlet } from 'react-router';

import { useSuggestionsAvailability } from '@/features/suggestions/application/useSuggestionsAvailability';

import { NotFoundPage } from '../NotFoundPage';

/**
 * Renders its routes only while suggestions are configured; otherwise the pages do not exist
 * (PD-205). It goes inside RequireAuth, which already handles loading and anonymous sessions.
 */
export function RequireSuggestions() {
  const { suggestions } = useSuggestionsAvailability();

  return suggestions ? <Outlet /> : <NotFoundPage />;
}
