import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';

import { formatPrice } from '@/features/catalog/domain/format';
import { productPath } from '@/features/catalog/domain/productPath';
import { ProductImage } from '@/features/catalog/ui/components/ProductImage';
import { Checkbox } from '@/shared/ui/atoms/Checkbox/Checkbox';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { cn } from '@/shared/ui/lib/cn';

import type { SectionId } from '../../domain/sections';
import type { ListItem, ProductItem } from '../../domain/shoppingList';
import { ListItemMenu } from './ListItemMenu';

interface ListItemRowProps {
  item: ListItem;
  /** Name of the product's supermarket, when it is a known one. */
  supermarketName: string | null;
  onCheckedChange: (checked: boolean) => void;
  onRemove: () => void;
  /** A section id chosen by hand, or `null` to follow the catalog ("Otros" for free text, PD-92). */
  onSectionChange: (section: SectionId | null) => void;
}

/** One item: check it, see its quantity and price and reach the rest in its "⋯" menu (PD-159). */
export function ListItemRow({
  item,
  supermarketName,
  onCheckedChange,
  onRemove,
  onSectionChange,
}: ListItemRowProps) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const name = itemName(item) ?? t('lists.item.unknownProduct');
  const price = item.type === 'product' ? shownPrice(item.product) : null;
  const secondary = item.type === 'product' ? secondaryLine(item.product, supermarketName) : '';

  return (
    <li className="flex items-center gap-2 py-1">
      <label className="flex size-11 shrink-0 cursor-pointer items-center justify-center">
        <Checkbox
          aria-label={name}
          checked={item.checked}
          onChange={(event) => {
            onCheckedChange(event.target.checked);
          }}
        />
      </label>
      {item.type === 'product' ? (
        <ItemImage item={item} name={name} />
      ) : (
        // Same width as the image, so free text lines up with the product names (PD-97).
        <div aria-hidden="true" className="w-12 shrink-0" />
      )}
      <div className="flex min-w-0 flex-1 flex-col">
        <Text as="span" weight="medium" className={cn(item.checked && 'text-muted line-through')}>
          {item.type === 'product' && item.product.name !== null ? (
            <Link to={productPath(item.product.id)} className="underline-offset-2 hover:underline">
              {name}
            </Link>
          ) : (
            name
          )}
        </Text>
        {secondary === '' ? null : (
          <Text as="span" size="sm" tone="muted">
            {secondary}
          </Text>
        )}
        {item.type === 'product' && !item.product.available ? (
          <Text as="span" size="sm" tone="danger" weight="medium">
            {t('lists.item.unavailable')}
          </Text>
        ) : null}
      </div>
      <div className="flex shrink-0 flex-col items-end">
        <Text as="span" size="sm" tone="muted">
          {t('lists.item.quantity', { count: item.quantity })}
        </Text>
        {price === null ? null : (
          <Text as="span" size="sm" weight="medium">
            {price}
          </Text>
        )}
      </div>
      <ListItemMenu
        item={item}
        name={name}
        onViewProduct={
          item.type === 'product' && item.product.name !== null
            ? () => {
                void navigate(productPath(item.product.id));
              }
            : null
        }
        onRemove={onRemove}
        onSectionChange={onSectionChange}
      />
    </li>
  );
}

/**
 * The product image, faded once checked (PD-97). For a known product it links to its page like
 * the name (PD-48), but out of the tab order and hidden from assistive technology, which the
 * name link already serves.
 */
function ItemImage({ item, name }: { item: ProductItem; name: string }) {
  const image = (
    <ProductImage src={item.product.imageUrl} name={name} size="sm" faded={item.checked} />
  );
  if (item.product.name === null) {
    return image;
  }
  return (
    <Link to={productPath(item.product.id)} tabIndex={-1} aria-hidden="true" className="shrink-0">
      {image}
    </Link>
  );
}

/** The text of the item, or the product name; `null` for a product the catalog no longer knows. */
function itemName(item: ListItem): string | null {
  return item.type === 'text' ? item.text : item.product.name;
}

/** The unit price of an available product with a price. */
function shownPrice(product: ProductItem['product']): string | null {
  return product.available && product.priceCents !== null ? formatPrice(product.priceCents) : null;
}

/** Brand and supermarket, when known. */
function secondaryLine(product: ProductItem['product'], supermarketName: string | null): string {
  return [product.brand, supermarketName].filter((part) => part !== null).join(' · ');
}
