import { ChefHat, List, Receipt, Search, User } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Outlet, useLocation, useNavigate } from 'react-router';

import { useCurrentUser } from '@/features/auth/application/useCurrentUser';
import { UserMenuContainer } from '@/features/auth/ui/containers/UserMenuContainer';
import { Text } from '@/shared/ui/atoms/Text/Text';
import { cn } from '@/shared/ui/lib/cn';
import { BottomNav } from '@/shared/ui/organisms/BottomNav/BottomNav';
import type { NavItem } from '@/shared/ui/organisms/navItem';
import { TopNav } from '@/shared/ui/organisms/TopNav/TopNav';
import { useIsDesktop } from '@/shared/ui/viewport/useIsDesktop';

import {
  contentWidth,
  currentSection,
  isPublicPath,
  navSections,
  type NavSection,
} from './navigation';

const sectionIcons = {
  lists: List,
  recipes: ChefHat,
  receipts: Receipt,
  search: Search,
  profile: User,
} as const;

export function AppShell() {
  const { t } = useTranslation();
  const { pathname } = useLocation();
  const navigate = useNavigate();
  const session = useCurrentUser();
  const desktop = useIsDesktop();

  const showNavigation = session.status === 'authenticated' && !isPublicPath(pathname);
  const current = currentSection(pathname);
  const items: NavItem[] = (Object.keys(navSections) as NavSection[]).map((section) => ({
    to: navSections[section].to,
    label: t(`nav.${section}`),
    icon: sectionIcons[section],
    current: section === current,
  }));

  return (
    <div className="min-h-screen bg-surface">
      {showNavigation && desktop ? (
        <TopNav
          label={t('nav.label')}
          brand={t('app.name')}
          items={items}
          searchLabel={t('nav.searchField')}
          onSearch={(query) => {
            void navigate({
              pathname: '/search',
              search: new URLSearchParams({ q: query }).toString(),
            });
          }}
          end={<UserMenuContainer />}
        />
      ) : (
        <header className="flex items-center justify-between gap-4 bg-background px-4 py-2 shadow-sm">
          <Text as="span" size="lg" weight="bold">
            {t('app.name')}
          </Text>
          {showNavigation ? <UserMenuContainer /> : null}
        </header>
      )}
      <main
        className={cn(
          'mx-auto px-4 py-6',
          contentWidth(pathname) === 'wide' ? 'max-w-6xl' : 'max-w-3xl',
          showNavigation && !desktop && 'pb-24',
        )}
      >
        <Outlet />
      </main>
      {showNavigation && !desktop ? <BottomNav label={t('nav.label')} items={items} /> : null}
    </div>
  );
}
