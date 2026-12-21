import { Head, Link } from '@inertiajs/react';
import { Images } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import type { ProfileData } from '@/components/profile/profile-form';
import { useLanguage } from '@/lib/language';
import { edit } from '@/routes/member-profile';
import { index as photosIndex } from '@/routes/member-profile/photos';

export default function ShowProfile({ profile }: { profile: ProfileData }) {
    const { messages } = useLanguage();
    const text = messages.profile;

    const statusLabels = {
        never_married: text.neverMarried,
        divorced: text.divorced,
        widowed: text.widowed,
    };
    const rows: [string, string | null][] = [
        [text.fullName, profile.full_name],
        [text.gender, text[profile.gender]],
        [text.dateOfBirth, profile.date_of_birth],
        [text.country, profile.country],
        [text.city, profile.city],
        [text.education, profile.education],
        [text.occupation, profile.occupation],
        [text.maritalStatus, statusLabels[profile.marital_status]],
        [text.bio, profile.bio],
    ].filter((row): row is [string, string] => Boolean(row[1]));

    return (
        <>
            <Head title={text.showTitle} />
            <main className="mx-auto w-full max-w-4xl flex-1 space-y-6 p-4 pt-8 sm:p-6 sm:pt-10 lg:p-8 lg:pt-12">
                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 className="text-2xl font-semibold">
                                {text.showTitle}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {text.privacyNote}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link href={photosIndex()}>
                                    <Images aria-hidden="true" />
                                    {text.managePhotos}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={edit()}>{text.edit}</Link>
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="space-y-2">
                            <div className="flex justify-between gap-4 text-sm">
                                <span>{text.completion}</span>
                                <span>{profile.completion}%</span>
                            </div>
                            <progress
                                aria-label={text.completion}
                                value={profile.completion}
                                max={100}
                                className="h-2 w-full accent-primary"
                            />
                        </div>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            {rows.map(([label, value]) => (
                                <div key={label} className="space-y-1">
                                    <dt className="text-sm text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="font-medium break-words whitespace-pre-wrap">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
