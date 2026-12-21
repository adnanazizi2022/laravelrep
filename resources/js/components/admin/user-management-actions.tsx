import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    Ban,
    Eye,
    MoreHorizontal,
    Pencil,
    RotateCcw,
    Shield,
} from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MessagingApiError, messagingRequest } from '@/lib/messaging-api';
import { useLanguage } from '@/lib/language';
import { changeRole as changeUserRole } from '@/actions/App/Http/Controllers/Admin/AdminUserController';
import { show as showUser, edit as editUser } from '@/routes/admin/users';
import {
    reactivate,
    suspend,
} from '@/actions/App/Http/Controllers/Admin/UserSuspensionController';

type Props = {
    userId: number;
    role: 'user' | 'moderator' | 'admin';
    status: 'active' | 'suspended';
    isSelf: boolean;
};

type Action = 'suspend' | 'reactivate' | 'role';

export default function UserManagementActions({
    userId,
    role,
    status,
    isSelf,
}: Props) {
    const { messages, direction } = useLanguage();
    const { admin } = messages;
    const [action, setAction] = useState<Action | null>(null);
    const [reason, setReason] = useState('');
    const [expiry, setExpiry] = useState('');
    const [selectedRole, setSelectedRole] = useState(role);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const begin = (nextAction: Action) => {
        setAction(nextAction);
        setSelectedRole(role);
        setReason('');
        setExpiry('');
        setErrors({});
    };

    const close = () => {
        if (processing) {
            return;
        }

        setAction(null);
        setReason('');
        setExpiry('');
        setErrors({});
    };

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!action) {
            return;
        }

        setProcessing(true);
        setErrors({});

        try {
            if (action === 'role') {
                await messagingRequest(
                    changeUserRole({ user: userId }).url,
                    'PATCH',
                    { role: selectedRole, reason },
                );
                toast.success(admin.roleChangedSuccess);
            } else {
                const endpoint =
                    action === 'suspend'
                        ? suspend({ user: userId }).url
                        : reactivate({ user: userId }).url;
                const expectedStatus =
                    action === 'suspend' ? 'suspended' : 'active';
                const response = await messagingRequest<{
                    data: { account_status: 'active' | 'suspended' };
                }>(
                    endpoint,
                    'POST',
                    action === 'suspend'
                        ? { reason, ...(expiry ? { expires_at: expiry } : {}) }
                        : { reason },
                );
                if (response.data.account_status !== expectedStatus) {
                    throw new Error('The account status was not updated.');
                }
                toast.success(
                    action === 'suspend'
                        ? admin.suspendSuccess
                        : admin.reactivateSuccess,
                );
            }

            setAction(null);
            setReason('');
            setExpiry('');
            router.reload();
        } catch (error) {
            if (error instanceof MessagingApiError) {
                setErrors(
                    Object.fromEntries(
                        Object.entries(error.validationErrors).map(
                            ([field, messages]) => [
                                field,
                                messages[0] ?? admin.actionFailed,
                            ],
                        ),
                    ),
                );
            }
            toast.error(admin.actionFailed);
        } finally {
            setProcessing(false);
        }
    };

    const dialogTitle =
        action === 'suspend'
            ? admin.suspendConfirmation
            : action === 'reactivate'
              ? admin.reactivateConfirmation
              : admin.changeRoleConfirmation;
    const dialogDescription =
        action === 'suspend'
            ? admin.suspendDescription
            : action === 'reactivate'
              ? admin.reactivateDescription
              : admin.changeRoleDescription;

    return (
        <>
            <DropdownMenu dir={direction}>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={admin.actions}
                    >
                        <MoreHorizontal aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem asChild>
                        <Link href={showUser({ user: userId })}>
                            <Eye aria-hidden="true" />
                            {admin.viewDetails}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <Link href={editUser({ user: userId })}>
                            <Pencil aria-hidden="true" />
                            {admin.editUser}
                        </Link>
                    </DropdownMenuItem>
                    {!isSelf && (
                        <>
                            <DropdownMenuItem onSelect={() => begin('role')}>
                                <Shield aria-hidden="true" />
                                {admin.changeRole}
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            {status === 'suspended' ? (
                                <DropdownMenuItem
                                    onSelect={() => begin('reactivate')}
                                >
                                    <RotateCcw aria-hidden="true" />
                                    {admin.reactivateAccount}
                                </DropdownMenuItem>
                            ) : (
                                <DropdownMenuItem
                                    className="text-destructive focus:text-destructive"
                                    onSelect={() => begin('suspend')}
                                >
                                    <Ban aria-hidden="true" />
                                    {admin.suspendAccount}
                                </DropdownMenuItem>
                            )}
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog
                open={action !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        close();
                    }
                }}
            >
                <DialogContent closeLabel={admin.close}>
                    <DialogHeader>
                        <DialogTitle>{dialogTitle}</DialogTitle>
                        <DialogDescription>
                            {dialogDescription}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-5">
                        {action === 'role' && (
                            <div className="grid gap-2">
                                <Label htmlFor={`role-${userId}`}>
                                    {admin.role}
                                </Label>
                                <select
                                    id={`role-${userId}`}
                                    value={selectedRole}
                                    onChange={(event) =>
                                        setSelectedRole(
                                            event.target.value as typeof role,
                                        )
                                    }
                                    className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                >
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
                                <InputError message={errors.role} />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor={`admin-action-reason-${userId}`}>
                                {admin.reason}
                            </Label>
                            <textarea
                                id={`admin-action-reason-${userId}`}
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                                placeholder={
                                    action === 'role'
                                        ? admin.roleChangeReasonPlaceholder
                                        : admin.reasonPlaceholder
                                }
                                maxLength={2000}
                                required
                                rows={4}
                                aria-invalid={Boolean(errors.reason)}
                                className="min-h-28 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                            />
                            <InputError message={errors.reason} />
                        </div>

                        {action === 'suspend' && (
                            <div className="grid gap-2">
                                <Label
                                    htmlFor={`admin-action-expiry-${userId}`}
                                >
                                    {admin.expiry}
                                </Label>
                                <Input
                                    id={`admin-action-expiry-${userId}`}
                                    type="datetime-local"
                                    value={expiry}
                                    onChange={(event) =>
                                        setExpiry(event.target.value)
                                    }
                                    aria-invalid={Boolean(errors.expires_at)}
                                />
                                <p className="text-sm text-muted-foreground">
                                    {admin.expiryHint}
                                </p>
                                <InputError message={errors.expires_at} />
                            </div>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={close}
                                disabled={processing}
                            >
                                {admin.cancel}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? admin.submitting : admin.confirm}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
