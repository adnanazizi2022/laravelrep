import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import AdminLayout from '@/components/admin/admin-layout';
import UserAccountActions from '@/components/admin/user-account-actions';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useLanguage } from '@/lib/language';
import { index as userIndex } from '@/routes/admin/users';

type AdminUserDetail = {
    id: number;
    name: string;
    email: string;
    role: 'user' | 'moderator' | 'admin';
    gender: string | null;
    city: string | null;
    country: string | null;
    email_verified: boolean;
    account_status: 'active' | 'suspended';
    registered_at: string | null;
    suspended_at: string | null;
    suspension_expires_at: string | null;
    suspension_reason: string | null;
};

type Props = {
    user: AdminUserDetail;
    isSelf: boolean;
};

function formatDate(value: string | null, locale: string): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

export default function AdminUserShow({ user, isSelf }: Props) {
    const { messages, locale, direction } = useLanguage();
    const { admin } = messages;
    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;
    const roleLabels = {
        user: admin.userRole,
        moderator: admin.moderatorRole,
        admin: admin.adminRole,
    };
    const genderLabels: Record<string, string> = {
        female: admin.female,
        male: admin.male,
        other: admin.otherGender,
    };
    const details = [
        { label: admin.id, value: user.id.toLocaleString(locale) },
        { label: admin.name, value: user.name },
        { label: admin.email, value: user.email },
        { label: admin.role, value: roleLabels[user.role] },
        {
            label: admin.gender,
            value: user.gender
                ? (genderLabels[user.gender] ?? user.gender)
                : '—',
        },
        { label: admin.city, value: user.city ?? '—' },
        { label: admin.country, value: user.country ?? '—' },
        {
            label: admin.emailStatus,
            value: user.email_verified ? admin.verified : admin.unverified,
        },
        {
            label: admin.accountStatus,
            value:
                user.account_status === 'suspended'
                    ? admin.suspended
                    : admin.active,
        },
        {
            label: admin.registrationDate,
            value: formatDate(user.registered_at, locale),
        },
    ];

    return (
        <>
            <Head title={`${admin.userDetails} #${user.id}`} />
            <AdminLayout title={admin.userDetails}>
                <section className="space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Button asChild variant="outline">
                            <Link href={userIndex()}>
                                <BackIcon aria-hidden="true" />
                                {admin.backToUsers}
                            </Link>
                        </Button>

                        <UserAccountActions
                            userId={user.id}
                            status={user.account_status}
                            isSelf={isSelf}
                        />
                    </div>

                    <Card>
                        <CardHeader className="flex-row items-start justify-between gap-4">
                            <div>
                                <h2 className="text-xl font-semibold">
                                    {user.name}
                                </h2>
                                <p
                                    dir="ltr"
                                    className="mt-1 text-start text-sm text-muted-foreground"
                                >
                                    {user.email}
                                </p>
                            </div>
                            <Badge
                                variant={
                                    user.account_status === 'suspended'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {user.account_status === 'suspended'
                                    ? admin.suspended
                                    : admin.active}
                            </Badge>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-x-8 gap-y-5 sm:grid-cols-2 lg:grid-cols-3">
                                {details.map(({ label, value }) => (
                                    <div key={label} className="min-w-0">
                                        <dt className="text-sm text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="mt-1 font-medium break-words">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </CardContent>
                    </Card>

                    {user.suspended_at && (
                        <Card>
                            <CardHeader>
                                <h2 className="text-lg font-semibold">
                                    {admin.suspended}
                                </h2>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid gap-x-8 gap-y-5 sm:grid-cols-2 lg:grid-cols-3">
                                    <div>
                                        <dt className="text-sm text-muted-foreground">
                                            {admin.suspensionDate}
                                        </dt>
                                        <dd className="mt-1 font-medium">
                                            {formatDate(
                                                user.suspended_at,
                                                locale,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-sm text-muted-foreground">
                                            {admin.suspensionExpiry}
                                        </dt>
                                        <dd className="mt-1 font-medium">
                                            {user.suspension_expires_at
                                                ? formatDate(
                                                      user.suspension_expires_at,
                                                      locale,
                                                  )
                                                : admin.notProvided}
                                        </dd>
                                    </div>
                                    <div className="sm:col-span-2 lg:col-span-1">
                                        <dt className="text-sm text-muted-foreground">
                                            {admin.suspensionReason}
                                        </dt>
                                        <dd className="mt-1 font-medium break-words">
                                            {user.suspension_reason ??
                                                admin.notProvided}
                                        </dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </Card>
                    )}
                </section>
            </AdminLayout>
        </>
    );
}
