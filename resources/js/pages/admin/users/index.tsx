import { Head, Link } from '@inertiajs/react';
import { Search, UserRound } from 'lucide-react';
import AdminLayout from '@/components/admin/admin-layout';
import UserManagementActions from '@/components/admin/user-management-actions';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/lib/language';
import { index as userIndex } from '@/routes/admin/users';

type AdminUser = {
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
    is_self: boolean;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    users: Paginated<AdminUser>;
    filters: {
        search: string;
        role: string;
        verification: string;
        status: string;
    };
};

function formatDate(value: string | null, locale: string): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(
        new Date(value),
    );
}

export default function AdminUsersIndex({ users, filters }: Props) {
    const { messages, locale } = useLanguage();
    const { admin } = messages;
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

    return (
        <>
            <Head title={admin.usersTitle} />
            <AdminLayout title={admin.usersTitle}>
                <section className="space-y-5">
                    <p className="max-w-3xl text-sm text-muted-foreground">
                        {admin.usersDescription}
                    </p>

                    <Card>
                        <CardContent className="p-4 sm:p-6">
                            <form
                                method="get"
                                action={userIndex().url}
                                className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"
                            >
                                <div className="grid gap-2 sm:col-span-2 xl:col-span-1">
                                    <Label htmlFor="admin-user-search">
                                        {admin.search}
                                    </Label>
                                    <Input
                                        id="admin-user-search"
                                        name="search"
                                        defaultValue={filters.search}
                                        placeholder={admin.searchPlaceholder}
                                        maxLength={120}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="admin-user-role">
                                        {admin.role}
                                    </Label>
                                    <select
                                        id="admin-user-role"
                                        name="role"
                                        defaultValue={filters.role}
                                        className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <option value="">
                                            {admin.allRoles}
                                        </option>
                                        <option value="user">
                                            {admin.userRole}
                                        </option>
                                        <option value="moderator">
                                            {admin.moderatorRole}
                                        </option>
                                        <option value="admin">
                                            {admin.adminRole}
                                        </option>
                                    </select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="admin-user-verification">
                                        {admin.verification}
                                    </Label>
                                    <select
                                        id="admin-user-verification"
                                        name="verification"
                                        defaultValue={filters.verification}
                                        className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <option value="">
                                            {admin.allVerification}
                                        </option>
                                        <option value="verified">
                                            {admin.verified}
                                        </option>
                                        <option value="unverified">
                                            {admin.unverified}
                                        </option>
                                    </select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="admin-user-status">
                                        {admin.accountStatus}
                                    </Label>
                                    <select
                                        id="admin-user-status"
                                        name="status"
                                        defaultValue={filters.status}
                                        className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <option value="">
                                            {admin.allStatuses}
                                        </option>
                                        <option value="active">
                                            {admin.active}
                                        </option>
                                        <option value="suspended">
                                            {admin.suspended}
                                        </option>
                                    </select>
                                </div>
                                <div className="flex items-end gap-2 sm:col-span-2 xl:col-span-5">
                                    <Button type="submit">
                                        <Search aria-hidden="true" />
                                        {admin.applyFilters}
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={userIndex()}>
                                            {admin.clearFilters}
                                        </Link>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    {users.data.length === 0 ? (
                        <Card>
                            <CardContent className="flex flex-col items-center gap-2 px-6 py-14 text-center">
                                <UserRound
                                    aria-hidden="true"
                                    className="size-8 text-muted-foreground"
                                />
                                <h3 className="font-semibold">
                                    {admin.noUsers}
                                </h3>
                                <p className="max-w-md text-sm text-muted-foreground">
                                    {admin.noUsersDescription}
                                </p>
                            </CardContent>
                        </Card>
                    ) : (
                        <Card>
                            <CardContent className="p-0">
                                <div
                                    role="region"
                                    aria-label={admin.usersTitle}
                                    tabIndex={0}
                                    className="overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring"
                                >
                                    <table className="w-full min-w-[1050px] text-start text-sm">
                                        <thead className="border-b bg-muted/40 text-muted-foreground">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.id}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.name}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.email}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.role}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.gender}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.city}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.country}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.emailStatus}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.accountStatus}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.registered}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    {admin.actions}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {users.data.map((user) => (
                                                <tr
                                                    key={user.id}
                                                    className="hover:bg-muted/20"
                                                >
                                                    <td className="px-4 py-3 tabular-nums">
                                                        {user.id}
                                                    </td>
                                                    <td className="px-4 py-3 font-medium">
                                                        {user.name}
                                                    </td>
                                                    <td
                                                        dir="ltr"
                                                        className="px-4 py-3 text-start"
                                                    >
                                                        {user.email}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {roleLabels[user.role]}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {user.gender
                                                            ? (genderLabels[
                                                                  user.gender
                                                              ] ?? user.gender)
                                                            : '—'}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {user.city ?? '—'}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {user.country ?? '—'}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <Badge
                                                            variant={
                                                                user.email_verified
                                                                    ? 'secondary'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {user.email_verified
                                                                ? admin.verified
                                                                : admin.unverified}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <Badge
                                                            variant={
                                                                user.account_status ===
                                                                'suspended'
                                                                    ? 'destructive'
                                                                    : 'secondary'
                                                            }
                                                        >
                                                            {user.account_status ===
                                                            'suspended'
                                                                ? admin.suspended
                                                                : admin.active}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {formatDate(
                                                            user.registered_at,
                                                            locale,
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <UserManagementActions
                                                            userId={user.id}
                                                            role={user.role}
                                                            status={
                                                                user.account_status
                                                            }
                                                            isSelf={
                                                                user.is_self
                                                            }
                                                        />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <footer className="flex flex-col gap-3 border-t px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                                    <p className="text-sm text-muted-foreground">
                                        {admin.showing} {users.from ?? 0}–
                                        {users.to ?? 0} {admin.of} {users.total}
                                    </p>
                                    <nav
                                        aria-label={`${admin.usersTitle} ${admin.actions}`}
                                        className="flex gap-2"
                                    >
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                            disabled={!users.prev_page_url}
                                        >
                                            {users.prev_page_url ? (
                                                <Link
                                                    href={users.prev_page_url}
                                                >
                                                    {admin.previous}
                                                </Link>
                                            ) : (
                                                <span>{admin.previous}</span>
                                            )}
                                        </Button>
                                        <span
                                            className="flex min-h-9 items-center px-2 text-sm text-muted-foreground"
                                            aria-live="polite"
                                        >
                                            {users.current_page} /{' '}
                                            {users.last_page}
                                        </span>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                            disabled={!users.next_page_url}
                                        >
                                            {users.next_page_url ? (
                                                <Link
                                                    href={users.next_page_url}
                                                >
                                                    {admin.next}
                                                </Link>
                                            ) : (
                                                <span>{admin.next}</span>
                                            )}
                                        </Button>
                                    </nav>
                                </footer>
                            </CardContent>
                        </Card>
                    )}
                </section>
            </AdminLayout>
        </>
    );
}
