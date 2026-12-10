import { Minus, Plus } from 'lucide-react';
import { useTranslation } from 'react-i18next';

import { formatPrice } from '@/features/catalog/domain/format';
import { ProductImage } from '@/features/catalog/ui/components/ProductImage';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';

import {
  canDecrease,
  canIncrease,
  type Ingredient,
  type IngredientProduct,
} from '../../domain/recipe';

interface IngredientRowProps {
  ingredient: Ingredient;
  pending: boolean;
  onQuantityChange: (quantity: number) => void;
  onRemove: () => void;
}

const stepperButton =
  'flex size-11 items-center justify-center rounded-full bg-surface text-foreground hover:bg-border focus-visible:outline-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50';

/** One ingredient: what it is, its quantity with a − / + stepper and its removal (PD-133, PD-175). */
export function IngredientRow({
  ingredient,
  pending,
  onQuantityChange,
  onRemove,
}: IngredientRowProps) {
  const { t } = useTranslation();
  const name =
    ingredient.type === 'text'
      ? ingredient.text
      : (ingredient.product.name ?? t('recipes.ingredients.unknownProduct'));
  const product = ingredient.type === 'product' ? ingredient.product : null;
  const secondary = product === null ? '' : secondaryLine(product);
  const price =
    product !== null && product.available && product.priceCents !== null
      ? formatPrice(product.priceCents)
      : null;

  return (
    <li className="flex flex-wrap items-center gap-2 py-2">
      {product === null ? (
        // Same width as the image, so free text lines up with the product names (PD-97).
        <div aria-hidden="true" className="w-12 shrink-0" />
      ) : (
        <div aria-hidden="true" className="shrink-0">
          <ProductImage src={product.imageUrl} name={name} size="sm" />
        </div>
      )}
      <div className="flex min-w-0 flex-1 flex-col">
        <Text as="span" weight="medium">
          {name}
        </Text>
        {secondary === '' ? null : (
          <Text as="span" size="sm" tone="muted">
            {secondary}
          </Text>
        )}
        {price === null ? null : (
          <Text as="span" size="sm">
            {price}
          </Text>
        )}
        {product !== null && !product.available ? (
          <Text as="span" size="sm" tone="danger" weight="medium">
            {t('recipes.ingredients.unavailable')}
          </Text>
        ) : null}
      </div>
      <div className="flex shrink-0 items-center gap-1">
        <button
          type="button"
          className={stepperButton}
          aria-label={t('recipes.ingredients.decrease', { name })}
          disabled={pending || !canDecrease(ingredient.quantity)}
          onClick={() => {
            onQuantityChange(ingredient.quantity - 1);
          }}
        >
          <Icon icon={Minus} size="sm" />
        </button>
        <span className="min-w-8 text-center font-medium">{ingredient.quantity}</span>
        <button
          type="button"
          className={stepperButton}
          aria-label={t('recipes.ingredients.increase', { name })}
          disabled={pending || !canIncrease(ingredient.quantity)}
          onClick={() => {
            onQuantityChange(ingredient.quantity + 1);
          }}
        >
          <Icon icon={Plus} size="sm" />
        </button>
        <Button
          variant="secondary"
          className="h-11"
          aria-label={t('recipes.ingredients.remove', { name })}
          disabled={pending}
          onClick={onRemove}
        >
          {t('recipes.ingredients.removeShort')}
        </Button>
      </div>
    </li>
  );
}

/** Brand and supermarket, when known. */
function secondaryLine(product: IngredientProduct): string {
  return [product.brand, product.supermarketName].filter((part) => part !== null).join(' · ');
}
