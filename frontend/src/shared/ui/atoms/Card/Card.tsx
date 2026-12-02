import { cva, type VariantProps } from 'class-variance-authority';
import type { ReactNode } from 'react';

import { cn } from '@/shared/ui/lib/cn';

const cardVariants = cva('rounded-xl bg-background text-foreground', {
  variants: {
    variant: {
      flat: 'border border-border',
      elevated: 'shadow-md',
      interactive:
        'block shadow-sm transition-shadow hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus',
    },
  },
  defaultVariants: { variant: 'flat' },
});

type CardProps = VariantProps<typeof cardVariants> & {
  as?: 'div' | 'section' | 'article' | 'li';
  /** Renders the card as a link, which is what makes an interactive card focusable. */
  href?: string;
  className?: string;
  'aria-labelledby'?: string;
  'aria-busy'?: boolean;
  children: ReactNode;
};

export function Card({
  as: Element = 'div',
  href,
  variant,
  className,
  children,
  ...aria
}: CardProps) {
  const classes = cn(cardVariants({ variant }), className);

  if (href !== undefined) {
    return (
      <a href={href} className={classes} {...aria}>
        {children}
      </a>
    );
  }
  return (
    <Element className={classes} {...aria}>
      {children}
    </Element>
  );
}
