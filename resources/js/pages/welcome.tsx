import { Head, Link, usePage } from '@inertiajs/react';
import { Heart, ShieldCheck, UsersRound } from 'lucide-react';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { Button } from '@/components/ui/button';
import { LanguageProvider, useLanguage } from '@/lib/language';
import { dashboard, login, register } from '@/routes';

function WelcomeContent() {
    const { auth } = usePage().props;
    const { messages } = useLanguage();
    const text = messages.welcome;
    const cards = [
        {
            icon: ShieldCheck,
            title: text.secure,
            description: text.secureDescription,
        },
        {
            icon: Heart,
            title: text.thoughtful,
            description: text.thoughtfulDescription,
        },
        {
            icon: UsersRound,
            title: text.family,
            description: text.familyDescription,
        },
    ];

    return (
        <>
            <Head title={messages.navigation.brand} />
            <div className="relative min-h-svh overflow-hidden">
                <header className="relative z-10 mx-auto flex w-[calc(100%-2rem)] max-w-7xl items-center justify-between gap-4 rounded-full border border-border/70 bg-card/80 px-5 py-3 shadow-sm shadow-primary/5 backdrop-blur-xl sm:mt-4 sm:w-[calc(100%-4rem)] sm:px-8 lg:px-10">
                    <a
                        href="#home"
                        className="flex items-center gap-3 text-lg font-semibold tracking-tight"
                    >
                        <span className="flex size-10 items-center justify-center rounded-xl bg-primary text-primary-foreground">
                            <Heart className="size-5" aria-hidden="true" />
                        </span>
                        {messages.navigation.brand}
                    </a>
                    <nav className="flex items-center gap-2 sm:gap-3">
                        <LocaleSwitcher />
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>
                                    {messages.navigation.dashboard}
                                </Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={login()}>
                                        {text.secondaryAction}
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    className="hidden sm:inline-flex"
                                >
                                    <Link href={register()}>
                                        {text.primaryAction}
                                    </Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main
                    id="home"
                    className="relative mx-auto w-full max-w-7xl px-5 pt-12 pb-16 sm:px-8 sm:pb-24 lg:px-12 lg:pt-20"
                >
                    <section className="grid items-center gap-12 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16">
                        <div className="max-w-2xl space-y-7">
                            <p className="inline-flex items-center gap-2 rounded-full border border-primary/15 bg-card/80 px-4 py-2 text-sm font-medium text-primary">
                                <span className="size-2 rounded-full bg-primary" />
                                {text.eyebrow}
                            </p>
                            <div className="space-y-5">
                                <h1 className="max-w-xl text-4xl leading-[1.12] font-semibold tracking-tight sm:text-5xl lg:text-7xl">
                                    {text.title}
                                </h1>
                                <p className="max-w-xl text-base leading-7 text-muted-foreground sm:text-lg sm:leading-8">
                                    {text.description}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-3">
                                {auth.user ? (
                                    <Button asChild size="lg">
                                        <Link href={dashboard()}>
                                            {messages.navigation.dashboard}
                                        </Link>
                                    </Button>
                                ) : (
                                    <>
                                        <Button asChild size="lg">
                                            <Link href={register()}>
                                                {text.primaryAction}
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            asChild
                                            size="lg"
                                        >
                                            <Link href={login()}>
                                                {text.secondaryAction}
                                            </Link>
                                        </Button>
                                    </>
                                )}
                            </div>
                        </div>

                        <div className="relative mx-auto w-full max-w-xl">
                            <div className="relative overflow-hidden rounded-3xl border border-border/70 bg-card p-5 shadow-[var(--shadow-card)] sm:p-8">
                                <div className="flex items-center justify-between border-b border-border/70 pb-5">
                                    <div className="space-y-1">
                                        <p className="text-sm font-medium text-muted-foreground">
                                            {text.eyebrow}
                                        </p>
                                        <p className="text-xl font-semibold">
                                            {messages.navigation.brand}
                                        </p>
                                    </div>
                                    <span className="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                        <Heart
                                            className="size-6"
                                            aria-hidden="true"
                                        />
                                    </span>
                                </div>
                                <div className="space-y-3 pt-5">
                                    {cards.map(
                                        (
                                            { icon: Icon, title, description },
                                            index,
                                        ) => (
                                            <div
                                                key={title}
                                                className="flex items-start gap-4 rounded-2xl bg-muted/75 p-4 sm:p-5"
                                            >
                                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-card text-primary shadow-sm">
                                                    <Icon
                                                        className="size-5"
                                                        aria-hidden="true"
                                                    />
                                                </span>
                                                <div className="space-y-1">
                                                    <h2 className="font-semibold">
                                                        {title}
                                                    </h2>
                                                    <p className="text-sm leading-6 text-muted-foreground">
                                                        {description}
                                                    </p>
                                                </div>
                                                <span className="ms-auto mt-1 text-xs text-muted-foreground">
                                                    0{index + 1}
                                                </span>
                                            </div>
                                        ),
                                    )}
                                </div>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </>
    );
}

export default function Welcome() {
    const locale = usePage().props.locale;

    return (
        <LanguageProvider initialLocale={locale}>
            <WelcomeContent />
        </LanguageProvider>
    );
}
