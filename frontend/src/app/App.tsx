import { QueryClientProvider, type QueryClient } from '@tanstack/react-query';
import type { i18n } from 'i18next';
import { useState } from 'react';
import { I18nextProvider } from 'react-i18next';
import { RouterProvider, type createBrowserRouter } from 'react-router';

import type { UserAdministration } from '@/features/admin/application/UserAdministration';
import { UserAdministrationContext } from '@/features/admin/application/userAdministrationContext';
import type { AuthGateway } from '@/features/auth/application/AuthGateway';
import { AuthGatewayContext } from '@/features/auth/application/authGatewayContext';
import type { ProductCatalog } from '@/features/catalog/application/ProductCatalog';
import { ProductCatalogContext } from '@/features/catalog/application/productCatalogContext';
import type { Recipes } from '@/features/recipes/application/Recipes';
import { RecipesContext } from '@/features/recipes/application/recipesContext';
import { createRecipesApi } from '@/features/recipes/infrastructure/recipesApi';
import type { ReceiptsApi } from '@/features/receipts/application/ReceiptsApi';
import { ReceiptsApiContext } from '@/features/receipts/application/receiptsApiContext';
import { createReceiptsApi } from '@/features/receipts/infrastructure/receiptsApi';
import type { ShoppingLists } from '@/features/shopping-list/application/ShoppingLists';
import { ShoppingListsContext } from '@/features/shopping-list/application/shoppingListsContext';
import { createShoppingListApi } from '@/features/shopping-list/infrastructure/shoppingListApi';
import type { SuggestionsApi } from '@/features/suggestions/application/SuggestionsApi';
import { SuggestionsApiContext } from '@/features/suggestions/application/suggestionsApiContext';
import { createSuggestionsApi } from '@/features/suggestions/infrastructure/suggestionsApi';
import type { SystemColorScheme } from '@/features/theme/application/SystemColorScheme';
import { ThemePreferenceProvider } from '@/features/theme/application/ThemePreferenceProvider';
import type { ThemePreferenceStore } from '@/features/theme/application/ThemePreferenceStore';
import { createLocalStorageThemePreferenceStore } from '@/features/theme/infrastructure/localStorageThemePreferenceStore';
import { createMatchMediaSystemColorScheme } from '@/features/theme/infrastructure/matchMediaSystemColorScheme';
import { createHttpClient } from '@/shared/http/httpClient';
import { createMatchMediaViewport } from '@/shared/ui/viewport/matchMediaViewport';
import type { Viewport } from '@/shared/ui/viewport/Viewport';
import { ViewportContext } from '@/shared/ui/viewport/viewportContext';

interface AppProps {
  router: ReturnType<typeof createBrowserRouter>;
  queryClient: QueryClient;
  i18n: i18n;
  productCatalog: ProductCatalog;
  authGateway: AuthGateway;
  userAdministration: UserAdministration;
  /** Defaults to the API client on this origin; tests pass a fake. */
  shoppingLists?: ShoppingLists;
  /** Defaults to the API client on this origin; tests pass a fake. */
  receipts?: ReceiptsApi;
  /** Defaults to the API client on this origin; tests pass a fake. */
  recipes?: Recipes;
  /** Defaults to the API client on this origin; tests pass a fake. */
  suggestions?: SuggestionsApi;
  /** Defaults to this browser's localStorage; tests pass an in-memory store. */
  themePreferenceStore?: ThemePreferenceStore;
  /** Defaults to the browser's prefers-color-scheme; tests pass a fake. */
  systemColorScheme?: SystemColorScheme;
  /** Defaults to the browser's window and the `md` breakpoint; tests pass a fake. */
  viewport?: Viewport;
}

/** Root component. Dependencies are injected so tests can use a memory router. */
export function App({
  router,
  queryClient,
  i18n,
  productCatalog,
  authGateway,
  userAdministration,
  shoppingLists,
  receipts,
  recipes,
  suggestions,
  themePreferenceStore,
  systemColorScheme,
  viewport,
}: AppProps) {
  const [lists] = useState(
    () =>
      shoppingLists ?? createShoppingListApi(createHttpClient({ baseUrl: window.location.origin })),
  );
  const [receiptsApi] = useState(
    () => receipts ?? createReceiptsApi(createHttpClient({ baseUrl: window.location.origin })),
  );
  const [recipesApi] = useState(
    () => recipes ?? createRecipesApi(createHttpClient({ baseUrl: window.location.origin })),
  );
  const [suggestionsApi] = useState(
    () =>
      suggestions ?? createSuggestionsApi(createHttpClient({ baseUrl: window.location.origin })),
  );
  const [themeStore] = useState(
    () => themePreferenceStore ?? createLocalStorageThemePreferenceStore(),
  );
  const [systemScheme] = useState(() => systemColorScheme ?? createMatchMediaSystemColorScheme());
  const [browserViewport] = useState(() => viewport ?? createMatchMediaViewport());

  return (
    <QueryClientProvider client={queryClient}>
      <I18nextProvider i18n={i18n}>
        <AuthGatewayContext value={authGateway}>
          <UserAdministrationContext value={userAdministration}>
            <ProductCatalogContext value={productCatalog}>
              <ShoppingListsContext value={lists}>
                <ReceiptsApiContext value={receiptsApi}>
                  <RecipesContext value={recipesApi}>
                    <SuggestionsApiContext value={suggestionsApi}>
                      <ThemePreferenceProvider store={themeStore} systemColorScheme={systemScheme}>
                        <ViewportContext value={browserViewport}>
                          <RouterProvider router={router} />
                        </ViewportContext>
                      </ThemePreferenceProvider>
                    </SuggestionsApiContext>
                  </RecipesContext>
                </ReceiptsApiContext>
              </ShoppingListsContext>
            </ProductCatalogContext>
          </UserAdministrationContext>
        </AuthGatewayContext>
      </I18nextProvider>
    </QueryClientProvider>
  );
}
