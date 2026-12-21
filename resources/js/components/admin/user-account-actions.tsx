import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MessagingApiError, messagingRequest } from '@/lib/messaging-api';
import { useLanguage } from '@/lib/language';
import {
    reactivate,
    suspend,
} from '@/actions/App/Http/Controllers/Admin/UserSuspensionController';

type Props = {
    userId: number;
    status: 'active' | 'suspended';
    isSelf: boolean;
};

type Action = 'suspend' | 'reactivate';

export default function UserAccountActions({ userId, status, isSelf }: Props) {
    const { messages } = useLanguage();
    const { admin } = messages;
    const [action, setAction] = useState<Action | null>(null);
    const [reason, setReason] = useState('');
    const [expiry, setExpiry] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    if (isSelf) {
        return null;
    }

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
            const url =
                action === 'suspend'
                    ? suspend({ user: userId }).url
                    : reactivate({ user: userId }).url;
            const body =
                action === 'suspend'
                    ? {
                          reason,
                          ...(expiry ? { expires_at: expiry } : {}),
                      }
                    : { reason };

            await messagingRequest(url, 'POST', body);
            toast.success(
                action === 'suspend'
                    ? admin.suspendSuccess
                    : admin.reactivateSuccess,
            );
            setAction(null);
            setReason('');
            setExpiry('');
            router.reload({ only: ['user'] });
        } catch (error) {
            if (error instanceof MessagingApiError) {
                const fieldErrors = Object.fromEntries(
                    Object.entries(error.validationErrors).map(
                        ([field, messages]) => [
                            field,
                            messages[0] ?? admin.actionFailed,
                        ],
                    ),
                );
                setErrors(fieldErrors);
            }

            toast.error(admin.actionFailed);
        } finally {
            setProcessing(false);
        }
    };

    return (
        <>
            {status === 'suspended' ? (
                <Button
                    type="button"
                    variant="default"
                    onClick={() => setAction('reactivate')}
                >
                    {admin.reactivateAccount}
                </Button>
            ) : (
                <Button
                    type="button"
                    variant="destructive"
                    onClick={() => setAction('suspend')}
                >
                    {admin.suspendAccount}
                </Button>
            )}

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
                        <DialogTitle>
                            {action === 'suspend'
                                ? admin.suspendConfirmation
                                : admin.reactivateConfirmation}
                        </DialogTitle>
                        <DialogDescription>
                            {action === 'suspend'
                                ? admin.suspendDescription
                                : admin.reactivateDescription}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-5">
                        <div className="grid gap-2">
                            <Label htmlFor="admin-action-reason">
                                {admin.reason}
                            </Label>
                            <textarea
                                id="admin-action-reason"
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                                placeholder={admin.reasonPlaceholder}
                                maxLength={2000}
                                required
                                rows={4}
                                aria-invalid={Boolean(errors.reason)}
                                aria-describedby={
                                    errors.reason
                                        ? 'admin-action-reason-error'
                                        : undefined
                                }
                                className="min-h-28 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                            />
                            <InputError
                                id="admin-action-reason-error"
                                message={errors.reason}
                            />
                        </div>

                        {action === 'suspend' && (
                            <div className="grid gap-2">
                                <Label htmlFor="admin-action-expiry">
                                    {admin.expiry}
                                </Label>
                                <Input
                                    id="admin-action-expiry"
                                    type="datetime-local"
                                    value={expiry}
                                    onChange={(event) =>
                                        setExpiry(event.target.value)
                                    }
                                    aria-invalid={Boolean(errors.expires_at)}
                                    aria-describedby={
                                        errors.expires_at
                                            ? 'admin-action-expiry-error'
                                            : undefined
                                    }
                                />
                                <p className="text-sm text-muted-foreground">
                                    {admin.expiryHint}
                                </p>
                                <InputError
                                    id="admin-action-expiry-error"
                                    message={errors.expires_at}
                                />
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
