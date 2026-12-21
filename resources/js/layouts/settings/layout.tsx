import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';
import { useLanguage } from '@/lib/language';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: null,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { messages } = useLanguage();
    const labels = messages.settings;
    const localizedNavItems: NavItem[] = [
        { ...sidebarNavItems[0], title: labels.profile },
        { ...sidebarNavItems[1], title: labels.security },
        { ...sidebarNavItems[2], title: labels.appearance },
    ];

    return (
        <div className="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:space-y-8 sm:px-6 sm:py-8 lg:px-8">
            <div className="rounded-2xl border border-border/70 bg-card px-5 py-5 shadow-sm sm:px-6">
                <Heading
                    title={labels.title}
                    description={labels.description}
                />
            </div>

            <div className="flex min-w-0 flex-col gap-4 lg:flex-row lg:gap-8">
                <aside className="w-full shrink-0 lg:w-56">
                    <nav
                        className="flex flex-row gap-2 overflow-x-auto rounded-2xl border border-border/70 bg-card p-2 lg:flex-col"
                        aria-label={labels.title}
                    >
                        {localizedNavItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn(
                                    'h-auto w-auto shrink-0 justify-start px-3 py-2 text-start whitespace-normal lg:w-full',
                                    {
                                        'bg-accent text-accent-foreground':
                                            isCurrentOrParentUrl(item.href),
                                    },
                                )}
                            >
                                <Link
                                    href={item.href}
                                    aria-current={
                                        isCurrentOrParentUrl(item.href)
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="lg:hidden" />

                <div className="min-w-0 flex-1">
                    <section className="w-full max-w-4xl space-y-6 rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:space-y-8 sm:p-8">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
