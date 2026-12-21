import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, ShieldCheck, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/lib/language';
import {
    show as showIdentityVerification,
    store as storeIdentityVerification,
} from '@/routes/identity-verifications';

type UploadDocument = {
    type: string;
    file: File | null;
};

type VerificationRequest = {
    id: number;
    status: 'submitted' | 'under_review' | 'approved' | 'rejected';
    submitted_at: string | null;
    decided_at: string | null;
    rejection_reason: string | null;
    documents: {
        id: number;
        type: string;
        mime_type: string;
        size_bytes: number;
    }[];
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function IdentityVerificationIndex({
    requests,
}: {
    requests: Paginated<VerificationRequest>;
}) {
    const { messages, locale } = useLanguage();
    const text = messages.identityVerification;
    const form = useForm<{ documents: UploadDocument[] }>({
        documents: [{ type: 'tazkira', file: null }],
    });
    const formErrors = form.errors as Record<string, string | undefined>;
    const activeRequest = requests.data.some((request) =>
        ['submitted', 'under_review'].includes(request.status),
    );
    const statuses = {
        submitted: text.submitted,
        under_review: text.underReview,
        approved: text.approved,
        rejected: text.rejected,
    };
    const documentTypes: Record<string, string> = {
        tazkira: text.tazkira,
        passport: text.passport,
        national_id: text.nationalId,
        other: text.otherDocument,
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(storeIdentityVerification().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const updateDocument = (index: number, patch: Partial<UploadDocument>) => {
        form.setData(
            'documents',
            form.data.documents.map((document, documentIndex) =>
                documentIndex === index ? { ...document, ...patch } : document,
            ),
        );
    };

    return (
        <>
            <Head title={text.title} />
            <main className="mx-auto w-full max-w-5xl flex-1 space-y-6 p-4 pt-8 sm:p-6 lg:p-8">
                <header className="max-w-3xl space-y-2">
                    <div className="flex items-center gap-3">
                        <ShieldCheck
                            aria-hidden="true"
                            className="size-6 text-primary"
                        />
                        <h1 className="text-2xl font-semibold">{text.title}</h1>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {text.description}
                    </p>
                </header>

                <section className="border-s-4 border-primary/60 bg-muted/40 px-4 py-3 text-sm">
                    <p>{text.privacyNotice}</p>
                    <p className="mt-1 text-muted-foreground">
                        {text.aiDecisionNotice}
                    </p>
                </section>

                {!activeRequest && (
                    <Card>
                        <CardHeader>
                            <h2 className="text-lg font-semibold">
                                {text.uploadDocuments}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {text.allowedFormats} {text.maximumFileSize}
                            </p>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="space-y-5">
                                {form.data.documents.map((document, index) => (
                                    <fieldset
                                        key={index}
                                        className="grid gap-4 border-b pb-5 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]"
                                    >
                                        <legend className="sr-only">{`${text.documentType} ${index + 1}`}</legend>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor={`identity-type-${index}`}
                                            >
                                                {text.documentType}
                                            </Label>
                                            <select
                                                id={`identity-type-${index}`}
                                                value={document.type}
                                                onChange={(event) =>
                                                    updateDocument(index, {
                                                        type: event.target
                                                            .value,
                                                    })
                                                }
                                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                {Object.entries(
                                                    documentTypes,
                                                ).map(([value, label]) => (
                                                    <option
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {label}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={
                                                    formErrors[
                                                        `documents.${index}.type`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor={`identity-file-${index}`}
                                            >
                                                {text.chooseFile}
                                            </Label>
                                            <Input
                                                id={`identity-file-${index}`}
                                                type="file"
                                                accept="image/jpeg,image/png,application/pdf"
                                                required
                                                onChange={(event) =>
                                                    updateDocument(index, {
                                                        file:
                                                            event.target
                                                                .files?.[0] ??
                                                            null,
                                                    })
                                                }
                                                aria-invalid={Boolean(
                                                    formErrors[
                                                        `documents.${index}.file`
                                                    ],
                                                )}
                                            />
                                            <span className="text-xs text-muted-foreground">
                                                {document.file?.name ??
                                                    text.noFileSelected}
                                            </span>
                                            <InputError
                                                message={
                                                    formErrors[
                                                        `documents.${index}.file`
                                                    ]
                                                }
                                            />
                                        </div>
                                        {form.data.documents.length > 1 && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="self-end"
                                                aria-label={text.removeDocument}
                                                title={text.removeDocument}
                                                onClick={() =>
                                                    form.setData(
                                                        'documents',
                                                        form.data.documents.filter(
                                                            (
                                                                _,
                                                                documentIndex,
                                                            ) =>
                                                                documentIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        )}
                                    </fieldset>
                                ))}

                                <InputError message={formErrors.documents} />
                                <div className="flex flex-wrap gap-2">
                                    {form.data.documents.length < 4 && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                form.setData('documents', [
                                                    ...form.data.documents,
                                                    {
                                                        type: 'passport',
                                                        file: null,
                                                    },
                                                ])
                                            }
                                        >
                                            <Plus aria-hidden="true" />
                                            {text.addDocument}
                                        </Button>
                                    )}
                                    <Button
                                        type="submit"
                                        disabled={
                                            form.processing ||
                                            !form.data.documents.some(
                                                (document) => document.file,
                                            )
                                        }
                                    >
                                        {form.processing
                                            ? text.submittingRequest
                                            : text.submitRequest}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <section
                    className="space-y-3"
                    aria-labelledby="verification-history-heading"
                >
                    <h2
                        id="verification-history-heading"
                        className="text-lg font-semibold"
                    >
                        {text.adminReview}
                    </h2>
                    {requests.data.length === 0 ? (
                        <p className="border-y py-6 text-sm text-muted-foreground">
                            {text.noRequestsDescription}
                        </p>
                    ) : (
                        <div className="divide-y border-y">
                            {requests.data.map((request) => (
                                <article
                                    key={request.id}
                                    className="flex flex-wrap items-center justify-between gap-4 py-4"
                                >
                                    <div className="space-y-1">
                                        <p className="font-medium">
                                            {text.requestNumber} #{request.id}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {text.submittedAt}:{' '}
                                            {request.submitted_at
                                                ? new Intl.DateTimeFormat(
                                                      locale,
                                                      { dateStyle: 'medium' },
                                                  ).format(
                                                      new Date(
                                                          request.submitted_at,
                                                      ),
                                                  )
                                                : '—'}
                                            {' · '}
                                            {text.documentCount}:{' '}
                                            {request.documents.length}
                                        </p>
                                        {request.rejection_reason && (
                                            <p className="text-sm text-destructive">
                                                {text.rejectionReason}:{' '}
                                                {request.rejection_reason}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <Badge
                                            variant={
                                                request.status === 'approved'
                                                    ? 'secondary'
                                                    : request.status ===
                                                        'rejected'
                                                      ? 'destructive'
                                                      : 'outline'
                                            }
                                        >
                                            {statuses[request.status]}
                                        </Badge>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={showIdentityVerification({
                                                    verificationRequest:
                                                        request.id,
                                                })}
                                            >
                                                {text.viewRequest}
                                            </Link>
                                        </Button>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                    {requests.last_page > 1 && (
                        <nav
                            className="flex justify-between gap-3"
                            aria-label={text.adminReview}
                        >
                            {requests.prev_page_url ? (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={requests.prev_page_url}>
                                        {messages.admin.previous}
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {requests.next_page_url ? (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={requests.next_page_url}>
                                        {messages.admin.next}
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </section>
            </main>
        </>
    );
}
