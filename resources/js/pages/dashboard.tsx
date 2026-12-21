import { Head, Link } from '@inertiajs/react';
import { Compass, Heart, UsersRound } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
} from '@/components/ui/card';
import { useLanguage } from '@/lib/language';
import { dashboard } from '@/routes';
import { index as discovery } from '@/routes/discovery';
import { index as interests } from '@/routes/interests';
import { index as family } from '@/routes/family';
import { create as createProfile } from '@/routes/member-profile';

export default function Dashboard({
    profileExists,
    profileCompletion,
}: {
    profileExists: boolean;
    profileCompletion: number;
}) {
    const { messages } = useLanguage();
    const { dashboard: dashboardMessages, navigation, common } = messages;
    const upcomingFeatures = [
        {
            title: navigation.discovery,
            description: dashboardMessages.features.discovery,
            icon: Compass,
            available: true,
            href: discovery(),
        },
        {
            title: navigation.interests,
            description: dashboardMessages.features.interests,
            icon: Heart,
            available: true,
            href: interests(),
        },
        {
            title: navigation.family,
            description: dashboardMessages.features.family,
            icon: UsersRound,
            available: true,
            href: family(),
        },
    ];

    return (
        <>
            <Head title={navigation.dashboard} />
            <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 p-4 sm:p-6 lg:p-8">
                <header className="relative overflow-hidden rounded-3xl border border-border/70 bg-card px-6 py-8 shadow-[var(--shadow-card)] sm:px-10 sm:py-10">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -end-10 -top-20 size-64 rounded-full border-[28px] border-primary/[0.07]"
                    />
                    <div className="space-y-2">
                        <p className="text-sm font-semibold tracking-wide text-primary">
                            {navigation.brand}
                        </p>
                        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                            {navigation.dashboard}
                        </h1>
                        <p className="max-w-2xl text-muted-foreground">
                            {dashboardMessages.intro}
                        </p>
                    </div>
                </header>

                <section
                    aria-labelledby="dashboard-overview"
                    className="grid gap-4 lg:grid-cols-2"
                >
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2
                                    id="dashboard-overview"
                                    className="text-lg font-semibold"
                                >
                                    {dashboardMessages.overview}
                                </h2>
                                {profileExists && (
                                    <Badge variant="outline">
                                        {profileCompletion}%
                                    </Badge>
                                )}
                            </div>
                            <CardDescription>
                                {dashboardMessages.profileCompletion}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {profileExists ? (
                                <>
                                    <p>{dashboardMessages.profileCreated}</p>
                                    <progress
                                        aria-label={
                                            dashboardMessages.profileCompletion
                                        }
                                        value={profileCompletion}
                                        max={100}
                                        className="h-2 w-full accent-primary"
                                    />
                                </>
                            ) : (
                                <>
                                    <p>{dashboardMessages.profilePending}</p>
                                    <Button asChild size="sm">
                                        <Link href={createProfile()}>
                                            {navigation.profile}
                                        </Link>
                                    </Button>
                                </>
                            )}
                            <p className="text-sm text-muted-foreground">
                                {dashboardMessages.privacyNote}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <h2 className="text-lg font-semibold">
                                {dashboardMessages.nextSteps}
                            </h2>
                            <CardDescription>
                                {dashboardMessages.nextStepsDescription}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm text-muted-foreground">
                                {dashboardMessages.upcomingFeaturesDescription}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                <section aria-labelledby="upcoming-features">
                    <div className="mb-4 space-y-1">
                        <h2
                            id="upcoming-features"
                            className="text-xl font-semibold tracking-tight"
                        >
                            {dashboardMessages.upcomingFeatures}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {dashboardMessages.upcomingFeaturesDescription}
                        </p>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {upcomingFeatures.map(
                            ({
                                title,
                                description,
                                icon: Icon,
                                available,
                                href,
                            }) => (
                                <Card key={title} className="h-full">
                                    <CardHeader>
                                        <div className="flex items-center justify-between gap-3">
                                            <Icon
                                                aria-hidden="true"
                                                className="size-5 text-primary"
                                            />
                                            {!available && (
                                                <Badge variant="secondary">
                                                    {common.comingSoon}
                                                </Badge>
                                            )}
                                        </div>
                                        <h3 className="pt-2 font-semibold">
                                            {title}
                                        </h3>
                                    </CardHeader>
                                    <CardContent className="text-sm text-muted-foreground">
                                        {href ? (
                                            <Link
                                                href={href}
                                                className="block rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                {description}
                                            </Link>
                                        ) : (
                                            description
                                        )}
                                    </CardContent>
                                </Card>
                            ),
                        )}
                    </div>
                </section>
            </main>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
