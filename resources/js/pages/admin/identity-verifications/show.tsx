import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Download,
    RefreshCw,
    ShieldCheck,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import AdminLayout from '@/components/admin/admin-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/lib/language';
import { index, decision } from '@/routes/admin/identity-verifications';
import documents from '@/routes/admin/identity-verifications/documents';

type AnalysisResult = {
    text: string;
    page_count: number;
    mean_confidence: number | null;
    warnings: string[];
};

type ReviewDocument = {
    id: number;
    type: string;
    mime_type: string;
    size_bytes: number;
    analysis: null | {
        status: 'pending' | 'processing' | 'completed' | 'failed';
        attempts: number;
        analyzed_at: string | null;
        failure_code: string | null;
        result: AnalysisResult | null;
    };
};

type ReviewRequest = {
    id: number;
    status: 'submitted' | 'under_review' | 'approved' | 'rejected';
    submitted_at: string | null;
    decided_at: string | null;
    user: { id: number; name: string; email: string };
    documents: ReviewDocument[];
    decision: null | {
        id: number;
        admin_user_id: number;
        decision: 'approved' | 'rejected';
        reason: string | null;
        decided_at: string | null;
    };
};

export default function IdentityVerificationReview({
    verificationRequest,
    ocrEnabled,
}: {
    verificationRequest: ReviewRequest;
    ocrEnabled: boolean;
}) {
    const { messages, direction, locale } = useLanguage();
    const text = messages.identityVerification;
    const admin = messages.admin;
    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;
    const statusLabels = {
        submitted: text.submitted,
        under_review: text.underReview,
        approved: text.approved,
        rejected: text.rejected,
    };
    const analysisStatusLabels = {
        pending: text.analysisPending,
        processing: text.analysisProcessing,
        completed: text.analysisCompleted,
        failed: text.analysisFailed,
    };
    const documentTypes: Record<string, string> = {
        tazkira: text.tazkira,
        passport: text.passport,
        national_id: text.nationalId,
        other: text.otherDocument,
    };
    const form = useForm<{
        decision: '' | 'approved' | 'rejected';
        reason: string;
    }>({
        decision: '',
        reason: '',
    });
    const locked = verificationRequest.decision !== null;

    const submitDecision = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(
            decision({ verificationRequest: verificationRequest.id }).url,
            {
                preserveScroll: true,
                onSuccess: () => toast.success(text.decisionSaved),
                onError: () => toast.error(admin.actionFailed),
            },
        );
    };

    return (
        <>
            <Head title={`${text.requestNumber} #${verificationRequest.id}`} />
            <AdminLayout title={admin.identityVerifications}>
                <section className="mx-auto w-full max-w-5xl space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Button variant="outline" asChild>
                            <Link href={index()}>
                                <BackIcon aria-hidden="true" />
                                {text.adminReview}
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            title={admin.next}
                            aria-label={admin.next}
                            onClick={() => router.reload()}
                        >
                            <RefreshCw aria-hidden="true" />
                        </Button>
                    </div>

                    <header className="flex flex-wrap items-center justify-between gap-4 border-b pb-4">
                        <div>
                            <div className="flex items-center gap-3">
                                <ShieldCheck
                                    aria-hidden="true"
                                    className="size-6 text-primary"
                                />
                                <h2 className="text-2xl font-semibold">
                                    {text.requestNumber} #
                                    {verificationRequest.id}
                                </h2>
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {verificationRequest.user.name} ·{' '}
                                <span dir="ltr">
                                    {verificationRequest.user.email}
                                </span>
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {text.submittedAt}:{' '}
                                {verificationRequest.submitted_at ? (
                                    <time
                                        dateTime={
                                            verificationRequest.submitted_at
                                        }
                                    >
                                        {new Intl.DateTimeFormat(locale, {
                                            dateStyle: 'medium',
                                            timeStyle: 'short',
                                        }).format(
                                            new Date(
                                                verificationRequest.submitted_at,
                                            ),
                                        )}
                                    </time>
                                ) : (
                                    '—'
                                )}
                            </p>
                        </div>
                        <Badge
                            variant={
                                verificationRequest.status === 'approved'
                                    ? 'secondary'
                                    : verificationRequest.status === 'rejected'
                                      ? 'destructive'
                                      : 'outline'
                            }
                        >
                            {statusLabels[verificationRequest.status]}
                        </Badge>
                    </header>

                    <section
                        className="space-y-4"
                        aria-labelledby="review-documents-heading"
                    >
                        <div>
                            <h3
                                id="review-documents-heading"
                                className="text-lg font-semibold"
                            >
                                {text.originalDocument}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {text.privacyNotice}
                            </p>
                        </div>
                        {verificationRequest.documents.map((document) => {
                            const originalUrl = documents.show({
                                verificationRequest: verificationRequest.id,
                                document: document.id,
                            }).url;
                            const previewUrl = `${originalUrl}?preview=1`;
                            const analysis = document.analysis;

                            return (
                                <article
                                    key={document.id}
                                    className="space-y-4 rounded-2xl border border-border/70 bg-card p-4 shadow-[var(--shadow-card)] sm:p-5"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <h4 className="font-medium">
                                                {documentTypes[document.type] ??
                                                    document.type}
                                            </h4>
                                            <p className="text-sm text-muted-foreground">
                                                {document.mime_type} ·{' '}
                                                {Math.ceil(
                                                    document.size_bytes / 1024,
                                                )}{' '}
                                                KB
                                            </p>
                                        </div>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a href={originalUrl} download>
                                                <Download aria-hidden="true" />
                                                {text.downloadOriginal}
                                            </a>
                                        </Button>
                                    </div>

                                    {document.mime_type ===
                                    'application/pdf' ? (
                                        <iframe
                                            title={`${text.previewDocument}: ${documentTypes[document.type] ?? document.type}`}
                                            src={previewUrl}
                                            className="h-[min(70vh,720px)] w-full rounded-xl border border-border bg-muted"
                                            sandbox=""
                                            referrerPolicy="no-referrer"
                                        />
                                    ) : (
                                        <img
                                            src={previewUrl}
                                            alt={`${text.previewDocument}: ${documentTypes[document.type] ?? document.type}`}
                                            className="max-h-[70vh] w-full rounded-xl border border-border bg-muted object-contain"
                                            referrerPolicy="no-referrer"
                                        />
                                    )}

                                    <section
                                        className="border-s-4 border-s-primary/70 bg-muted/40 px-4 py-3"
                                        aria-label={text.analysisTitle}
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <h4 className="font-semibold">
                                                {text.analysisTitle}
                                            </h4>
                                            <Badge variant="outline">
                                                {ocrEnabled
                                                    ? analysisStatusLabels[
                                                          analysis?.status ??
                                                              'pending'
                                                      ]
                                                    : text.analysisNotConfigured}
                                            </Badge>
                                        </div>
                                        <p className="mt-2 text-sm text-muted-foreground">
                                            {text.analysisNotice}
                                        </p>
                                        {analysis?.result && (
                                            <div className="mt-4 space-y-3">
                                                <dl className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                                                    <div>
                                                        <dt className="inline text-muted-foreground">
                                                            {text.pageCount}
                                                            :{' '}
                                                        </dt>
                                                        <dd className="inline">
                                                            {
                                                                analysis.result
                                                                    .page_count
                                                            }
                                                        </dd>
                                                    </div>
                                                    {analysis.result
                                                        .mean_confidence !==
                                                        null && (
                                                        <div>
                                                            <dt className="inline text-muted-foreground">
                                                                {
                                                                    text.confidence
                                                                }
                                                                :{' '}
                                                            </dt>
                                                            <dd className="inline">
                                                                {
                                                                    analysis
                                                                        .result
                                                                        .mean_confidence
                                                                }
                                                                %
                                                            </dd>
                                                        </div>
                                                    )}
                                                </dl>
                                                <div>
                                                    <h5 className="text-sm font-medium">
                                                        {text.extractedText}
                                                    </h5>
                                                    <pre className="mt-1 max-h-80 overflow-auto rounded-xl border border-border bg-background p-3 text-sm wrap-break-word whitespace-pre-wrap">
                                                        {analysis.result.text ||
                                                            text.noExtractedText}
                                                    </pre>
                                                </div>
                                                {analysis.result.warnings
                                                    .length > 0 && (
                                                    <div>
                                                        <h5 className="text-sm font-medium">
                                                            {
                                                                text.analysisWarnings
                                                            }
                                                        </h5>
                                                        <ul className="list-inside list-disc text-sm text-muted-foreground">
                                                            {analysis.result.warnings.map(
                                                                (warning) => (
                                                                    <li
                                                                        key={
                                                                            warning
                                                                        }
                                                                    >
                                                                        {
                                                                            warning
                                                                        }
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </section>
                                </article>
                            );
                        })}
                    </section>

                    <Card>
                        <CardHeader>
                            <h3 className="text-lg font-semibold">
                                {text.humanDecision}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {text.aiDecisionNotice}
                            </p>
                        </CardHeader>
                        <CardContent>
                            {locked ? (
                                <div className="space-y-2">
                                    <Badge
                                        variant={
                                            verificationRequest.decision
                                                ?.decision === 'approved'
                                                ? 'secondary'
                                                : 'destructive'
                                        }
                                    >
                                        {verificationRequest.decision
                                            ?.decision === 'approved'
                                            ? text.approved
                                            : text.rejected}
                                    </Badge>
                                    {verificationRequest.decision?.reason && (
                                        <p className="text-sm whitespace-pre-wrap">
                                            {
                                                verificationRequest.decision
                                                    .reason
                                            }
                                        </p>
                                    )}
                                    <p className="text-sm text-muted-foreground">
                                        {text.decisionLocked}
                                    </p>
                                </div>
                            ) : (
                                <form
                                    onSubmit={submitDecision}
                                    className="space-y-4"
                                >
                                    <div
                                        className="flex flex-wrap gap-2"
                                        role="group"
                                        aria-label={text.humanDecision}
                                    >
                                        <Button
                                            type="button"
                                            variant={
                                                form.data.decision ===
                                                'approved'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            aria-pressed={
                                                form.data.decision ===
                                                'approved'
                                            }
                                            onClick={() =>
                                                form.setData(
                                                    'decision',
                                                    'approved',
                                                )
                                            }
                                        >
                                            {text.approve}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant={
                                                form.data.decision ===
                                                'rejected'
                                                    ? 'destructive'
                                                    : 'outline'
                                            }
                                            aria-pressed={
                                                form.data.decision ===
                                                'rejected'
                                            }
                                            onClick={() =>
                                                form.setData(
                                                    'decision',
                                                    'rejected',
                                                )
                                            }
                                        >
                                            {text.reject}
                                        </Button>
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {form.data.decision === 'approved'
                                            ? text.approveDescription
                                            : form.data.decision === 'rejected'
                                              ? text.rejectDescription
                                              : text.humanDecision}
                                    </p>
                                    {form.data.decision === 'rejected' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="identity-rejection-reason">
                                                {text.rejectionReason}
                                            </Label>
                                            <textarea
                                                id="identity-rejection-reason"
                                                value={form.data.reason}
                                                maxLength={2000}
                                                required
                                                onChange={(event) =>
                                                    form.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    form.errors.reason,
                                                )}
                                                className="min-h-28 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                            />
                                            <InputError
                                                message={form.errors.reason}
                                            />
                                        </div>
                                    )}
                                    <Button
                                        type="submit"
                                        disabled={
                                            form.processing ||
                                            form.data.decision === ''
                                        }
                                    >
                                        {form.processing
                                            ? admin.submitting
                                            : text.submitDecision}
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </section>
            </AdminLayout>
        </>
    );
}
