import { useId } from 'react';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Input } from '@/shared/ui/atoms/Input/Input';
import { Label } from '@/shared/ui/atoms/Label/Label';
import { Text } from '@/shared/ui/atoms/Text/Text';

export interface ShareLinkFieldCopy {
  label: string;
  hint: string;
  copy: string;
  copied: string;
}

interface ShareLinkFieldProps {
  /** The full secret link, e.g. https://lista.example/recipes/join/… */
  link: string;
  copied: boolean;
  onCopy: () => void;
  copy: ShareLinkFieldCopy;
}

/** The owner's secret link to something they share, shown and copied in full (PD-136, PD-182). */
export function ShareLinkField({ link, copied, onCopy, copy }: ShareLinkFieldProps) {
  const linkId = useId();
  const hintId = useId();

  return (
    <div className="flex flex-col gap-2">
      <Label htmlFor={linkId}>{copy.label}</Label>
      <div className="flex gap-2">
        <Input
          id={linkId}
          readOnly
          value={link}
          aria-describedby={hintId}
          onFocus={(event) => {
            event.target.select();
          }}
        />
        <Button variant="secondary" onClick={onCopy}>
          {copy.copy}
        </Button>
      </div>
      <span id={hintId}>
        <Text as="span" size="sm" tone="muted">
          {copy.hint}
        </Text>
      </span>
      <div role="status">
        {copied ? (
          <Text size="sm" weight="medium">
            {copy.copied}
          </Text>
        ) : null}
      </div>
    </div>
  );
}
