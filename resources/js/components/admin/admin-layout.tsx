import { Link, usePage } from '@inertiajs/react';
import { LayoutDashboard, LogOut, Settings, UsersRound } from 'lucide-react';
import { useLanguage } from '@/lib/language';
import { index as adminDashboard } from '@/routes/admin';
import { index as userManagement } from '@/routes/admin/users';
import { edit as settings } from '@/routes/profile';
import { logout } from '@/routes';

type Props = {
    title: string;
    children: React.ReactNode;
};

export default function AdminLayout({ title, children }: Props) {
    const { messages } = useLanguage();
    const { admin, navigation } = messages;
    const currentPath = usePage().url.split('?')[0];

    const links = [
        {
            href: adminDashboard().url,
            label: admin.dashboard,
            icon: LayoutDashboard,
        },
        {
            href: userManagement().url,
            label: admin.userManagement,
            icon: UsersRound,
        },
        {
            href: settings().url,
            label: navigation.settings,
            icon: Settings,
        },
    ];

    return (
        <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
            <header className="relative overflow-hidden rounded-3xl border border-border/70 bg-card p-5 shadow-[var(--shadow-card)] sm:p-6 lg:p-8">
                <div className="relative flex flex-col gap-6">
                    <div>
                        <p className="text-sm font-semibold tracking-wide text-primary">
                            {admin.title}
                        </p>
                        <h1 className="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">
                            {title}
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base">
                            {admin.description}
                        </p>
                    </div>

                    <nav
                        aria-label={admin.title}
                        className="flex flex-wrap items-center gap-2"
                    >
                        {links.map(({ href, label, icon: Icon }) => {
                            const active =
                                currentPath === href ||
                                (href === userManagement().url &&
                                    currentPath.startsWith(`${href}/`));

                            return (
                                <Link
                                    key={href}
                                    href={href}
                                    aria-current={active ? 'page' : undefined}
                                    className={`inline-flex min-h-10 max-w-full items-center gap-2 rounded-xl border px-4 py-2 text-start text-sm font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none ${
                                        active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-background/80 hover:bg-accent'
                                    }`}
                                >
                                    <Icon
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {label}
                                </Link>
                            );
                        })}

                        <Link
                            href={logout()}
                            method="post"
                            as="button"
                            className="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl border border-border bg-background px-4 py-2 text-sm font-semibold transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none sm:ms-auto sm:w-auto"
                        >
                            <LogOut aria-hidden="true" className="size-4" />
                            {admin.logout}
                        </Link>
                    </nav>
                </div>
            </header>

            {children}
        </main>
    );
}
