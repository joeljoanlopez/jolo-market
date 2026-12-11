import type { RouteObject } from 'react-router';

import { UsersPageContainer } from '@/features/admin/ui/containers/UsersPageContainer';
import { ActivationPageContainer } from '@/features/auth/ui/containers/ActivationPageContainer';
import { LoginPageContainer } from '@/features/auth/ui/containers/LoginPageContainer';
import { ProfilePageContainer } from '@/features/auth/ui/containers/ProfilePageContainer';
import { SetupPageContainer } from '@/features/auth/ui/containers/SetupPageContainer';
import type { Product } from '@/features/catalog/domain/product';
import { ProductPageContainer } from '@/features/catalog/ui/containers/ProductPageContainer';
import { SearchPageContainer } from '@/features/catalog/ui/containers/SearchPageContainer';

import {
  AddToRecipeContainer,
  BackToRecipeContainer,
} from '@/features/recipes/ui/containers/AddToRecipeContainer';
import { RecipeBookContainer } from '@/features/recipes/ui/containers/RecipeBookContainer';
import { RecipeJoinPageContainer } from '@/features/recipes/ui/containers/RecipeJoinPageContainer';
import { RecipePageContainer } from '@/features/recipes/ui/containers/RecipePageContainer';
import { ReceiptJoinPageContainer } from '@/features/receipts/ui/containers/ReceiptJoinPageContainer';
import { ReceiptPageContainer } from '@/features/receipts/ui/containers/ReceiptPageContainer';
import { ReceiptsPageContainer } from '@/features/receipts/ui/containers/ReceiptsPageContainer';
import { AdminSuggestionsPageContainer } from '@/features/suggestions/ui/containers/AdminSuggestionsPageContainer';
import { SuggestionsPageContainer } from '@/features/suggestions/ui/containers/SuggestionsPageContainer';
import { AddToListContainer } from '@/features/shopping-list/ui/containers/AddToListContainer';
import { BackToListContainer } from '@/features/shopping-list/ui/containers/BackToListContainer';
import { JoinPageContainer } from '@/features/shopping-list/ui/containers/JoinPageContainer';
import { ListPageContainer } from '@/features/shopping-list/ui/containers/ListPageContainer';

import { AdminLayout } from './AdminLayout';
import { AppShell } from './AppShell';
import { HomeRoute } from './HomeRoute';
import { RequireAdmin } from './guards/RequireAdmin';
import { RequireAuth } from './guards/RequireAuth';
import { RequireSetupDone } from './guards/RequireSetupDone';
import { RequireSuggestions } from './guards/RequireSuggestions';
import { NotFoundPage } from './NotFoundPage';
import { OldReceiptRedirect } from './OldReceiptRedirect';

// The catalog never imports the shopping-list feature: its pages get this action from here.
function addToList(product: Product, listId?: string) {
  return (
    <AddToListContainer productId={product.id} productName={product.name} targetListId={listId} />
  );
}

function backToList(listId: string) {
  return <BackToListContainer listId={listId} />;
}

// Same for "Añadir a la receta" when the search comes from a recipe (PD-203).
function addToRecipe(product: Product, recipeId: string) {
  return (
    <AddToRecipeContainer productId={product.id} productName={product.name} recipeId={recipeId} />
  );
}

function backToRecipe(recipeId: string, listId: string | undefined) {
  return <BackToRecipeContainer recipeId={recipeId} listId={listId} />;
}

export const routes: RouteObject[] = [
  {
    element: <AppShell />,
    children: [
      { path: 'activate/:token', element: <ActivationPageContainer /> },
      { path: 'setup', element: <SetupPageContainer /> },
      {
        element: <RequireSetupDone />,
        children: [
          { path: 'login', element: <LoginPageContainer /> },
          {
            element: <RequireAuth />,
            children: [
              { index: true, element: <HomeRoute /> },
              {
                path: 'search',
                element: (
                  <SearchPageContainer
                    renderProductActions={addToList}
                    renderListLink={backToList}
                    renderRecipeActions={addToRecipe}
                    renderRecipeLink={backToRecipe}
                  />
                ),
              },
              {
                path: 'product/:productId',
                element: <ProductPageContainer renderProductActions={addToList} />,
              },
              { path: 'profile', element: <ProfilePageContainer /> },
              { path: 'lists/:listId', element: <ListPageContainer /> },
              { path: 'lists/:listId/receipts/:receiptId', element: <OldReceiptRedirect /> },
              // Inside RequireAuth: a visitor without a session logs in first and comes back.
              { path: 'join/:token', element: <JoinPageContainer /> },
              { path: 'recipes', element: <RecipeBookContainer /> },
              { path: 'recipes/:recipeId', element: <RecipePageContainer /> },
              { path: 'recipes/join/:token', element: <RecipeJoinPageContainer /> },
              { path: 'receipts', element: <ReceiptsPageContainer /> },
              { path: 'receipts/:receiptId', element: <ReceiptPageContainer /> },
              { path: 'receipts/join/:token', element: <ReceiptJoinPageContainer /> },
              {
                element: <RequireSuggestions />,
                children: [{ path: 'suggestions', element: <SuggestionsPageContainer /> }],
              },
              {
                element: <RequireAdmin />,
                children: [
                  {
                    element: <AdminLayout />,
                    children: [
                      { path: 'admin/users', element: <UsersPageContainer /> },
                      {
                        element: <RequireSuggestions />,
                        children: [
                          { path: 'admin/suggestions', element: <AdminSuggestionsPageContainer /> },
                        ],
                      },
                    ],
                  },
                ],
              },
              { path: '*', element: <NotFoundPage /> },
            ],
          },
        ],
      },
    ],
  },
];
