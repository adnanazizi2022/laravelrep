import { Head, Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import AdminLayout from '@/components/admin/admin-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useLanguage } from '@/lib/language';
import { show } from '@/routes/admin/identity-verifications';

type AnalysisSummary = {
    status: 'pending' | 'processing' | 'completed' | 'failed';
    attempts: number;
};

type ReviewRequest = {
    id: number;
    status: 'submitted' | 'under_review' | 'approved' | 'rejected';
    submitted_at: string | null;
    user: { id: number; name: string; email: string };
    documents: {
        id: number;
        type: string;
        mime_type: string;
        size_bytes: number;
        analysis: AnalysisSummary | null;
    }[];
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function IdentityVerificationsIndex({
    requests,
    ocrEnabled,
}: {
    requests: Paginated<ReviewRequest>;
    ocrEnabled: boolean;
}) {
    const { messages, locale } = useLanguage();
    const text = messages.identityVerification;
    const admin = messages.admin;
    const statuses = {
        submitted: text.submitted,
        under_review: text.underReview,
        approved: text.approved,
        rejected: text.rejected,
    };
    const analysisStatuses = {
        pending: text.analysisPending,
        processing: text.analysisProcessing,
        completed: text.analysisCompleted,
        failed: text.analysisFailed,
    };

    return (
        <>
            <Head title={admin.identityVerifications} />
            <AdminLayout title={admin.identityVerifications}>
                <section className="space-y-5">
                    <p className="max-w-3xl text-sm text-muted-foreground">
                        {text.description}
                    </p>

                    {requests.data.length === 0 ? (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {text.noRequests}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-3">
                            {requests.data.map((request) => (
                                <article
                                    key={request.id}
                                    className="grid min-w-0 gap-4 rounded-2xl border border-border/70 bg-card p-4 shadow-[var(--shadow-card)] sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:p-5"
                                >
                                    <div className="min-w-0 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="font-semibold">
                                                {text.requestNumber} #
                                                {request.id}
                                            </h3>
                                            <Badge
                                                variant={
                                                    request.status ===
                                                    'approved'
                                                        ? 'secondary'
                                                        : request.status ===
                                                            'rejected'
                                                          ? 'destructive'
                                                          : 'outline'
                                                }
                                            >
                                                {statuses[request.status]}
                                            </Badge>
                                        </div>
                                        <p className="text-sm wrap-break-word">
                                            {request.user.name} ·{' '}
                                            <span dir="ltr">
                                                {request.user.email}
                                            </span>
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {text.submittedAt}:{' '}
                                            {request.submitted_at ? (
                                                <time
                                                    dateTime={
                                                        request.submitted_at
                                                    }
                                                >
                                                    {new Intl.DateTimeFormat(
                                                        locale,
                                                        {
                                                            dateStyle: 'medium',
                                                        },
                                                    ).format(
                                                        new Date(
                                                            request.submitted_at,
                                                        ),
                                                    )}
                                                </time>
                                            ) : (
                                                '—'
                                            )}{' '}
                                            · {text.documentCount}:{' '}
                                            {request.documents.length}
                                        </p>
                                        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                            {request.documents.map(
                                                (document) => (
                                                    <li key={document.id}>
                                                        {document.type}:{' '}
                                                        {ocrEnabled
                                                            ? analysisStatuses[
                                                                  document
                                                                      .analysis
                                                                      ?.status ??
                                                                      'pending'
                                                              ]
                                                            : text.analysisNotConfigured}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={show({
                                                verificationRequest: request.id,
                                            })}
                                        >
                                            {text.adminReview}
                                            <ArrowUpRight aria-hidden="true" />
                                        </Link>
                                    </Button>
                                </article>
                            ))}
                        </div>
                    )}

                    {requests.last_page > 1 && (
                        <nav
                            className="flex justify-between gap-3"
                            aria-label={admin.identityVerifications}
                        >
                            {requests.prev_page_url ? (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={requests.prev_page_url}>
                                        {admin.previous}
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {requests.next_page_url ? (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={requests.next_page_url}>
                                        {admin.next}
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </section>
            </AdminLayout>
        </>
    );
}
