import { Breadcrumbs } from '@/components/breadcrumbs';
import { NotificationCenter } from '@/components/notification-center';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useLanguage } from '@/lib/language';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { messages } = useLanguage();
    const breadcrumbTitles: Record<string, string> = {
        Dashboard: messages.navigation.dashboard,
        Profile: messages.settings.profile,
        'Profile settings': messages.settings.profile,
        Security: messages.settings.security,
        'Security settings': messages.settings.security,
        'Appearance settings': messages.settings.appearance,
    };
    const localizedBreadcrumbs = breadcrumbs.map((breadcrumb) => ({
        ...breadcrumb,
        title: breadcrumbTitles[breadcrumb.title] ?? breadcrumb.title,
    }));

    return (
        <header className="sticky top-0 z-30 flex min-h-16 shrink-0 items-center justify-between gap-2 border-b border-border/70 bg-background/95 px-4 py-2 backdrop-blur-md sm:px-6 lg:px-8">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger
                    aria-label={messages.common.toggleSidebar}
                    className="-ms-1 shrink-0"
                />
                <Breadcrumbs
                    breadcrumbs={localizedBreadcrumbs}
                    ariaLabel={messages.common.breadcrumb}
                />
            </div>
            <div className="flex shrink-0 items-center gap-1">
                <NotificationCenter />
                <LocaleSwitcher />
            </div>
        </header>
    );
}
