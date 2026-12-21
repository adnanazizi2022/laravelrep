import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { toast } from 'sonner';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import AdminLayout from '@/components/admin/admin-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/lib/language';
import { show as showUser, update as updateUser } from '@/routes/admin/users';

type AdminUserEdit = {
    id: number;
    name: string;
    email: string;
    role: 'user' | 'moderator' | 'admin';
    gender: string | null;
    city: string | null;
    country: string | null;
    has_profile: boolean;
    email_verified: boolean;
};

type Props = {
    user: AdminUserEdit;
};

export default function AdminUserEdit({ user }: Props) {
    const { messages, direction } = useLanguage();
    const { admin } = messages;
    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;
    const form = useForm({
        name: user.name,
        email: user.email,
        gender: user.gender ?? '',
        city: user.city ?? '',
        country: user.country ?? '',
        reason: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(updateUser({ user: user.id }).url, {
            onSuccess: () => {
                toast.success(admin.editSuccess);
                router.visit(showUser({ user: user.id }).url);
            },
            onError: () => toast.error(admin.actionFailed),
        });
    };

    return (
        <>
            <Head title={admin.editUser} />
            <AdminLayout title={admin.editUser}>
                <section className="mx-auto w-full max-w-3xl space-y-5">
                    <Button variant="outline" asChild>
                        <Link href={showUser({ user: user.id })}>
                            <BackIcon aria-hidden="true" />
                            {admin.backToUsers}
                        </Link>
                    </Button>

                    <Card>
                        <CardHeader>
                            <h2 className="text-xl font-semibold">
                                {admin.editUser}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {admin.editUserDescription}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="grid gap-5">
                                <div className="grid gap-2">
                                    <Label htmlFor="admin-edit-name">
                                        {admin.name}
                                    </Label>
                                    <Input
                                        id="admin-edit-name"
                                        value={form.data.name}
                                        onChange={(event) =>
                                            form.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={255}
                                        required
                                        autoComplete="name"
                                        aria-invalid={Boolean(form.errors.name)}
                                    />
                                    <InputError message={form.errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="admin-edit-email">
                                        {admin.email}
                                    </Label>
                                    <Input
                                        id="admin-edit-email"
                                        type="email"
                                        value={form.data.email}
                                        onChange={(event) =>
                                            form.setData(
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={255}
                                        required
                                        autoComplete="email"
                                        aria-invalid={Boolean(
                                            form.errors.email,
                                        )}
                                    />
                                    <InputError message={form.errors.email} />
                                    <p className="text-sm text-muted-foreground">
                                        {admin.emailVerificationReset}
                                    </p>
                                    <Badge
                                        variant={
                                            user.email_verified
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                        className="w-fit"
                                    >
                                        {user.email_verified
                                            ? admin.verified
                                            : admin.unverified}
                                    </Badge>
                                </div>

                                {user.has_profile ? (
                                    <div className="grid gap-5 sm:grid-cols-2">
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="admin-edit-gender">
                                                {admin.gender}
                                            </Label>
                                            <select
                                                id="admin-edit-gender"
                                                value={form.data.gender}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'gender',
                                                        event.target.value,
                                                    )
                                                }
                                                required
                                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                <option value="female">
                                                    {admin.female}
                                                </option>
                                                <option value="male">
                                                    {admin.male}
                                                </option>
                                                <option value="other">
                                                    {admin.otherGender}
                                                </option>
                                            </select>
                                            <InputError
                                                message={form.errors.gender}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="admin-edit-city">
                                                {admin.city}
                                            </Label>
                                            <Input
                                                id="admin-edit-city"
                                                value={form.data.city}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'city',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={100}
                                                required
                                                aria-invalid={Boolean(
                                                    form.errors.city,
                                                )}
                                            />
                                            <InputError
                                                message={form.errors.city}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="admin-edit-country">
                                                {admin.country}
                                            </Label>
                                            <Input
                                                id="admin-edit-country"
                                                value={form.data.country}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'country',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={100}
                                                required
                                                aria-invalid={Boolean(
                                                    form.errors.country,
                                                )}
                                            />
                                            <InputError
                                                message={form.errors.country}
                                            />
                                        </div>
                                    </div>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        {admin.profileDetailsUnavailable}
                                    </p>
                                )}

                                <div className="grid gap-2">
                                    <Label htmlFor="admin-edit-reason">
                                        {admin.reason}
                                    </Label>
                                    <textarea
                                        id="admin-edit-reason"
                                        value={form.data.reason}
                                        onChange={(event) =>
                                            form.setData(
                                                'reason',
                                                event.target.value,
                                            )
                                        }
                                        placeholder={admin.reasonPlaceholder}
                                        maxLength={2000}
                                        required
                                        rows={4}
                                        aria-invalid={Boolean(
                                            form.errors.reason,
                                        )}
                                        className="min-h-28 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                    />
                                    <InputError message={form.errors.reason} />
                                </div>

                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            router.visit(
                                                showUser({ user: user.id }).url,
                                            )
                                        }
                                        disabled={form.processing}
                                    >
                                        {admin.cancel}
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing
                                            ? admin.submitting
                                            : admin.saveChanges}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </section>
            </AdminLayout>
        </>
    );
}
