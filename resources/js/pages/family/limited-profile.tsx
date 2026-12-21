import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useLanguage } from '@/lib/language';
import { index as familyIndex } from '@/routes/family';

type LimitedProfile = {
    full_name: string;
    gender: 'female' | 'male' | 'other';
    age: number;
    country: string;
    city: string;
    education: string | null;
};

export default function LimitedFamilyProfile({
    profile,
}: {
    profile: LimitedProfile;
}) {
    const { messages, direction } = useLanguage();
    const text = messages.family;
    const profileText = messages.profile;
    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;
    const genderLabels = {
        female: text.female,
        male: text.male,
        other: profileText.other,
    };
    const fields = [
        [text.fullName, profile.full_name],
        [text.gender, genderLabels[profile.gender]],
        [text.age, String(profile.age)],
        [text.country, profile.country],
        [text.city, profile.city],
        [text.education, profile.education ?? text.profileUnavailable],
    ];

    return (
        <>
            <Head title={text.limitedProfileTitle} />
            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 pt-8 sm:p-6 sm:pt-10 lg:p-8 lg:pt-12">
                <header className="space-y-4">
                    <Button asChild variant="outline" size="sm">
                        <Link href={familyIndex()}>
                            <BackIcon aria-hidden="true" />
                            {text.back}
                        </Link>
                    </Button>
                    <div className="space-y-3 rounded-3xl border border-primary/10 bg-card px-6 py-7 shadow-sm">
                        <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <ShieldCheck aria-hidden="true" />
                        </div>
                        <h1 className="text-3xl font-semibold tracking-tight">
                            {text.limitedProfileTitle}
                        </h1>
                    </div>
                </header>
                <Card>
                    <CardHeader className="border-b border-border/70 pb-5">
                        <h2 className="text-2xl font-semibold tracking-tight">
                            {profile.full_name}
                        </h2>
                    </CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2">
                        {fields.slice(1).map(([label, value]) => (
                            <div
                                key={label}
                                className="space-y-1 rounded-xl bg-muted/50 p-4"
                            >
                                <p className="text-sm text-muted-foreground">
                                    {label}
                                </p>
                                <p className="font-medium">{value}</p>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
