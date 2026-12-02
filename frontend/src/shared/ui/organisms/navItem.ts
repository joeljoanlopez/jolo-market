import type { LucideIcon } from 'lucide-react';

/** One entry of the main navigation, shared by the bottom bar and the top bar (PD-155). */
export interface NavItem {
  to: string;
  label: string;
  icon: LucideIcon;
  /** The entry of the section the user is in (PD-163). */
  current: boolean;
}
