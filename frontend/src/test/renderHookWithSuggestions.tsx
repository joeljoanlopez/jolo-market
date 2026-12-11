import { QueryClientProvider, type QueryClient } from '@tanstack/react-query';
import { renderHook } from '@testing-library/react';
import type { ReactNode } from 'react';

import { AuthGatewayContext } from '@/features/auth/application/authGatewayContext';
import { SuggestionsApiContext } from '@/features/suggestions/application/suggestionsApiContext';

import { FakeAuthGateway, maria } from './FakeAuthGateway';
import type { FakeSuggestionsApi } from './FakeSuggestionsApi';
import { createTestQueryClient } from './render';

/** Renders a suggestions hook with a fresh query client, the given fake and a session. */
export function renderHookWithSuggestions<T>(
  hook: () => T,
  suggestions: FakeSuggestionsApi,
  auth: FakeAuthGateway = FakeAuthGateway.loggedInAs(maria),
  queryClient: QueryClient = createTestQueryClient(),
) {
  const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <AuthGatewayContext value={auth}>
        <SuggestionsApiContext value={suggestions}>{children}</SuggestionsApiContext>
      </AuthGatewayContext>
    </QueryClientProvider>
  );
  return { ...renderHook(hook, { wrapper }), queryClient };
}
