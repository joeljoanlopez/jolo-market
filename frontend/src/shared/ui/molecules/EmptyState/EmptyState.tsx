import type { LucideIcon } from 'lucide-react';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';

interface EmptyStateProps {
  icon: LucideIcon;
  title: string;
  description?: string;
  /** The next step the user can take from here (PD-158). */
  action?: { label: string; onClick: () => void };
}

/** Tells the user a screen has nothing to show yet and what to do next. */
export function EmptyState({ icon, title, description, action }: EmptyStateProps) {
  return (
    <div className="flex flex-col items-center gap-3 px-4 py-8 text-center">
      <span className="flex size-12 items-center justify-center rounded-full bg-surface text-muted">
        <Icon icon={icon} size="lg" />
      </span>
      <Text as="h2" size="lg" weight="bold">
        {title}
      </Text>
      {description !== undefined && (
        <Text tone="muted" size="sm">
          {description}
        </Text>
      )}
      {action !== undefined && <Button onClick={action.onClick}>{action.label}</Button>}
    </div>
  );
}
