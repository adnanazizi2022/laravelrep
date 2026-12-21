import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ShieldCheck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/lib/language';
import { index } from '@/routes/identity-verifications';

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

export default function IdentityVerificationShow({
    verificationRequest,
}: {
    verificationRequest: VerificationRequest;
}) {
    const { messages, direction } = useLanguage();
    const text = messages.identityVerification;
    const status = {
        submitted: text.submitted,
        under_review: text.underReview,
        approved: text.approved,
        rejected: text.rejected,
    }[verificationRequest.status];
    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;

    return (
        <>
            <Head title={`${text.requestNumber} #${verificationRequest.id}`} />
            <main className="mx-auto w-full max-w-4xl flex-1 space-y-6 p-4 pt-8 sm:p-6 lg:p-8">
                <Button variant="outline" asChild>
                    <Link href={index()}>
                        <BackIcon aria-hidden="true" />
                        {text.title}
                    </Link>
                </Button>
                <header className="flex flex-wrap items-center justify-between gap-4 border-b pb-5">
                    <div className="flex items-center gap-3">
                        <ShieldCheck
                            aria-hidden="true"
                            className="size-6 text-primary"
                        />
                        <div>
                            <h1 className="text-2xl font-semibold">
                                {text.requestNumber} #{verificationRequest.id}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {text.submittedAt}:{' '}
                                {verificationRequest.submitted_at ?? '—'}
                            </p>
                        </div>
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
                        {status}
                    </Badge>
                </header>
                <section className="space-y-3">
                    <h2 className="font-semibold">{text.originalDocument}</h2>
                    <ul className="divide-y border-y">
                        {verificationRequest.documents.map((document) => (
                            <li
                                key={document.id}
                                className="flex flex-wrap justify-between gap-3 py-3 text-sm"
                            >
                                <span>
                                    {document.type} · {document.mime_type} ·{' '}
                                    {Math.ceil(document.size_bytes / 1024)} KB
                                </span>
                                <span>{text.privacyNotice}</span>
                            </li>
                        ))}
                    </ul>
                </section>
                {verificationRequest.rejection_reason && (
                    <section className="border-s-4 border-destructive/70 bg-muted/40 px-4 py-3">
                        <h2 className="font-semibold">
                            {text.rejectionReason}
                        </h2>
                        <p className="mt-1 text-sm whitespace-pre-wrap">
                            {verificationRequest.rejection_reason}
                        </p>
                    </section>
                )}
            </main>
        </>
    );
}
