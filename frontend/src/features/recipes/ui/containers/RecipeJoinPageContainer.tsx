import { Navigate, useParams } from 'react-router';

import { useJoinRecipe } from '../../application/useRecipeBook';
import { RecipeJoinStatus } from '../components/RecipeJoinStatus';

/** `/recipes/join/:token`: follows the recipe of a secret link, then opens it (PD-136). */
export function RecipeJoinPageContainer() {
  const { token = '' } = useParams();
  const join = useJoinRecipe(token);

  switch (join.status) {
    case 'joined':
      // Replace, so Back does not follow again or land on a used link.
      return <Navigate to={`/recipes/${join.recipeId}`} replace />;
    case 'error':
      return <RecipeJoinStatus status="error" onRetry={join.retry} />;
    case 'invalid':
    case 'joining':
      return <RecipeJoinStatus status={join.status} />;
  }
}
