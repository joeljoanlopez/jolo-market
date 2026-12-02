import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { cn } from '@/shared/ui/lib/cn';
import { Card } from '@/shared/ui/atoms/Card/Card';
import { Text } from '@/shared/ui/atoms/Text/Text';

import { formatPackaging } from '../../domain/format';
import type { Product } from '../../domain/product';
import { productPath } from '../../domain/productPath';
import { useUnitSymbols } from '../useUnitSymbols';
import { PriceTag } from './PriceTag';
import { ProductImage } from './ProductImage';
import { SupermarketBadge } from './SupermarketBadge';

interface ProductCardProps {
  product: Product;
  /** The cheapest unit price of its unit group (PD-33). */
  highlighted?: boolean;
  /** Actions on the product from other features, e.g. "Add to list". */
  actions?: ReactNode;
}

export function ProductCard({ product, highlighted = false, actions }: ProductCardProps) {
  const { t } = useTranslation();
  const unitSymbols = useUnitSymbols();

  return (
    <Card
      as="article"
      variant="elevated"
      className={cn('flex gap-3 p-3', highlighted && 'border-2 border-primary')}
    >
      <ProductImage src={product.imageUrl} name={product.name} size="md" />
      <div className="flex min-w-0 flex-1 flex-col items-start gap-1">
        <Text as="h2" weight="medium">
          <Link to={productPath(product.id)} className="underline-offset-2 hover:underline">
            {product.name}
          </Link>
        </Text>
        {product.brand !== null && (
          <Text as="span" size="sm" tone="muted">
            {product.brand}
          </Text>
        )}
        <SupermarketBadge supermarket={product.supermarket} />
        <Text as="span" size="sm" tone="muted">
          {product.packaging === null
            ? t('catalog.product.noPackaging')
            : formatPackaging(product.packaging, unitSymbols)}
        </Text>
        {actions}
      </div>
      <PriceTag
        priceCents={product.priceCents}
        unitPrice={product.unitPrice}
        highlighted={highlighted}
      />
    </Card>
  );
}
