import { cva, type VariantProps } from 'class-variance-authority';
import type { LucideIcon } from 'lucide-react';

import { cn } from '@/shared/ui/lib/cn';

const iconVariants = cva('shrink-0', {
  variants: {
    size: {
      sm: 'size-4',
      md: 'size-5',
      lg: 'size-6',
    },
  },
  defaultVariants: { size: 'md' },
});

type IconProps = VariantProps<typeof iconVariants> & {
  icon: LucideIcon;
  /** Set only when the icon is the sole content of a control (PD-157); otherwise it is decorative. */
  label?: string;
  className?: string;
};

export function Icon({ icon: Glyph, size, label, className }: IconProps) {
  const classes = cn(iconVariants({ size }), className);

  if (label === undefined) {
    return <Glyph aria-hidden="true" className={classes} />;
  }
  return <Glyph role="img" aria-label={label} className={classes} />;
}
