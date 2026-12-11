import { useTranslation } from 'react-i18next';
import { NavLink, Outlet } from 'react-router';

import { useSuggestionsAvailability } from '@/features/suggestions/application/useSuggestionsAvailability';
import { cn } from '@/shared/ui/lib/cn';

const linkClass =
  'flex min-h-11 items-center rounded-md px-3 font-sans text-base focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus';

/**
 * The administration pages. With suggestions there are two, linked by "Usuarios · Sugerencias";
 * without them there is no navigation (PD-212, PD-218).
 */
export function AdminLayout() {
  const { t } = useTranslation();
  const { suggestions } = useSuggestionsAvailability();

  return (
    <div className="flex flex-col gap-6">
      {suggestions ? (
        <nav aria-label={t('admin.nav.label')} className="flex gap-2 border-b border-border pb-2">
          {(['users', 'suggestions'] as const).map((page) => (
            <NavLink
              key={page}
              to={`/admin/${page}`}
              className={({ isActive }) =>
                cn(linkClass, isActive ? 'bg-surface font-bold text-primary' : 'text-foreground')
              }
            >
              {t(`admin.nav.${page}`)}
            </NavLink>
          ))}
        </nav>
      ) : null}
      <Outlet />
    </div>
  );
}
