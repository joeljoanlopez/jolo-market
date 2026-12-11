import { cva } from 'class-variance-authority';
import type { ComponentProps } from 'react';

import { cn } from '@/shared/ui/lib/cn';

const textareaVariants = cva(
  'min-h-32 w-full rounded-md border bg-background px-3 py-2 font-sans text-base text-foreground placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50',
  {
    variants: {
      invalid: {
        true: 'border-danger',
        false: 'border-border',
      },
    },
    defaultVariants: { invalid: false },
  },
);

type TextareaProps = ComponentProps<'textarea'> & {
  /** Marks the field as invalid both visually and for assistive technology. */
  invalid?: boolean;
};

/** Multi-line text with the same look as Input. */
export function Textarea({ invalid = false, className, ...props }: TextareaProps) {
  return (
    <textarea
      aria-invalid={invalid ? true : undefined}
      className={cn(textareaVariants({ invalid }), className)}
      {...props}
    />
  );
}
