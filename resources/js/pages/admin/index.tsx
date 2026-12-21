import { Head } from '@inertiajs/react';
import {
    BadgeCheck,
    CircleUserRound,
    ShieldAlert,
    ShieldCheck,
    UserCheck,
    UserRound,
    UsersRound,
} from 'lucide-react';
import AdminLayout from '@/components/admin/admin-layout';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useLanguage } from '@/lib/language';

type Props = {
    stats: {
        total_users: number;
        verified_users: number;
        unverified_users: number;
        active_users: number;
        suspended_users: number;
        admins: number;
        moderators: number;
    };
};

export default function AdminDashboard({ stats }: Props) {
    const { messages } = useLanguage();
    const { admin } = messages;
    const cards = [
        { label: admin.totalUsers, value: stats.total_users, icon: UsersRound },
        {
            label: admin.verifiedUsers,
            value: stats.verified_users,
            icon: BadgeCheck,
        },
        {
            label: admin.unverifiedUsers,
            value: stats.unverified_users,
            icon: CircleUserRound,
        },
        {
            label: admin.activeUsers,
            value: stats.active_users,
            icon: UserCheck,
        },
        {
            label: admin.suspendedUsers,
            value: stats.suspended_users,
            icon: ShieldAlert,
        },
        { label: admin.admins, value: stats.admins, icon: ShieldCheck },
        { label: admin.moderators, value: stats.moderators, icon: UserRound },
    ];

    return (
        <>
            <Head title={admin.title} />
            <AdminLayout title={admin.dashboard}>
                <section
                    aria-label={admin.title}
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                >
                    {cards.map(({ label, value, icon: Icon }) => (
                        <Card key={label} className="overflow-hidden">
                            <CardHeader className="flex-row items-start justify-between gap-4 space-y-0 pb-2">
                                <h2 className="text-sm font-medium text-muted-foreground">
                                    {label}
                                </h2>
                                <span className="rounded-xl bg-primary/10 p-2 text-primary">
                                    <Icon
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold tracking-tight tabular-nums">
                                    {value.toLocaleString()}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </section>
            </AdminLayout>
        </>
    );
}
