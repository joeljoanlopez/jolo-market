import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import {
  parseThemePreference,
  themePreferences,
  type ThemePreference,
} from '@/features/theme/domain/theme';
import { Alert } from '@/shared/ui/atoms/Alert/Alert';
import { Button } from '@/shared/ui/atoms/Button/Button';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { PopupPanel } from '@/shared/ui/organisms/PopupPanel/PopupPanel';

import { initialsOf } from '../../domain/currentUser';

interface UserMenuProps {
  username: string;
  /** Only ADMIN users see the admin entry point (PD-15). */
  showAdminLinks: boolean;
  /** Only when suggestions are configured (PD-205, PD-211). */
  showSuggestions: boolean;
  theme: ThemePreference;
  pending: boolean;
  failed: boolean;
  onThemeChange: (preference: ThemePreference) => void;
  onLogOut: () => void;
}

const linkClass =
  'flex min-h-11 items-center px-4 font-sans text-base text-foreground hover:bg-surface focus-visible:bg-surface focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus';

/** The avatar and its menu: who is logged in, the theme, the profile, the suggestions, the admin area and logout (PD-155, PD-211). */
export function UserMenu({
  username,
  showAdminLinks,
  showSuggestions,
  theme,
  pending,
  failed,
  onThemeChange,
  onLogOut,
}: UserMenuProps) {
  const { t } = useTranslation();
  const themeName = useId();

  return (
    <PopupPanel
      triggerLabel={t('auth.userMenu.open')}
      trigger={initialsOf(username)}
      triggerClassName="flex size-11 items-center justify-center rounded-full bg-primary font-sans text-sm font-bold text-primary-foreground hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
      panelLabel={t('auth.userMenu.open')}
      closeLabel={t('auth.userMenu.close')}
    >
      {(close) => (
        <div className="flex flex-col py-2">
          <Text weight="bold" className="px-4 py-2">
            {username}
          </Text>
          <div role="radiogroup" aria-label={t('theme.label')} className="flex flex-col px-4 pb-2">
            {themePreferences.map((preference) => (
              <label key={preference} className="flex min-h-11 items-center gap-3 font-sans">
                <input
                  type="radio"
                  name={themeName}
                  checked={theme === preference}
                  onChange={(event) => {
                    onThemeChange(parseThemePreference(event.target.value));
                  }}
                  value={preference}
                  className="size-4"
                />
                {t(`theme.options.${preference}`)}
              </label>
            ))}
          </div>
          <Link to="/profile" onClick={close} className={linkClass}>
            {t('auth.userMenu.profile')}
          </Link>
          {showSuggestions ? (
            <Link to="/suggestions" onClick={close} className={linkClass}>
              {t('auth.userMenu.suggestions')}
            </Link>
          ) : null}
          {showAdminLinks ? (
            <Link to="/admin/users" onClick={close} className={linkClass}>
              {t('auth.userMenu.admin')}
            </Link>
          ) : null}
          <div className="flex flex-col gap-2 px-4 pt-2">
            {failed ? <Alert>{t('auth.session.logOutFailed')}</Alert> : null}
            <Button variant="secondary" disabled={pending} onClick={onLogOut} className="h-11">
              {t('auth.userMenu.logOut')}
            </Button>
          </div>
        </div>
      )}
    </PopupPanel>
  );
}
