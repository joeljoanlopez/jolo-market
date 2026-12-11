import { render } from '@testing-library/react';
import { createMemoryRouter, type RouteObject } from 'react-router';

import { App } from '@/app/App';
import { routes as appRoutes } from '@/app/routes';

import { FakeAuthGateway } from './FakeAuthGateway';
import { FakeProductCatalog } from './FakeProductCatalog';
import { FakeReceiptsApi } from './FakeReceiptsApi';
import { FakeRecipes } from './FakeRecipes';
import { FakeShoppingLists } from './FakeShoppingLists';
import { FakeSuggestionsApi } from './FakeSuggestionsApi';
import { FakeSystemColorScheme } from './FakeSystemColorScheme';
import { FakeUserAdministration } from './FakeUserAdministration';
import { FakeViewport } from './FakeViewport';
import { testI18n } from './i18n';
import { InMemoryThemePreferenceStore } from './InMemoryThemePreferenceStore';
import { createTestQueryClient } from './render';

interface RenderAppOptions {
  auth?: FakeAuthGateway;
  catalog?: FakeProductCatalog;
  administration?: FakeUserAdministration;
  lists?: FakeShoppingLists;
  /** Shares the user and lists of `lists` unless given. */
  receipts?: FakeReceiptsApi;
  /** Shares the user, lists and catalog of `lists` unless given. */
  recipes?: FakeRecipes;
  suggestions?: FakeSuggestionsApi;
  themeStore?: InMemoryThemePreferenceStore;
  systemColorScheme?: FakeSystemColorScheme;
  /** A phone unless told otherwise. */
  viewport?: FakeViewport;
  routes?: RouteObject[];
}

/** Renders the whole app (providers + router) at `path`. Returns the router to read its location. */
export function renderApp(
  path: string,
  {
    auth = new FakeAuthGateway(),
    catalog = new FakeProductCatalog(),
    administration = new FakeUserAdministration(),
    lists = new FakeShoppingLists(),
    receipts = new FakeReceiptsApi(lists),
    recipes = new FakeRecipes(lists),
    suggestions = new FakeSuggestionsApi(),
    themeStore = new InMemoryThemePreferenceStore(),
    systemColorScheme = new FakeSystemColorScheme(),
    viewport = new FakeViewport(),
    routes = appRoutes,
  }: RenderAppOptions = {},
) {
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  render(
    <App
      router={router}
      queryClient={createTestQueryClient()}
      i18n={testI18n}
      productCatalog={catalog}
      authGateway={auth}
      userAdministration={administration}
      shoppingLists={lists}
      receipts={receipts}
      recipes={recipes}
      suggestions={suggestions}
      themePreferenceStore={themeStore}
      systemColorScheme={systemColorScheme}
      viewport={viewport}
    />,
  );
  return router;
}

/** Where the router is now, as `pathname + search`. */
export function locationOf(router: ReturnType<typeof createMemoryRouter>): string {
  return router.state.location.pathname + router.state.location.search;
}
