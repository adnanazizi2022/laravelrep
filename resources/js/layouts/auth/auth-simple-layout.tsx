import { Link } from '@inertiajs/react';
import { Heart, ShieldCheck, UsersRound } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useLanguage } from '@/lib/language';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { messages } = useLanguage();
    const { welcome, navigation } = messages;
    const highlights = [
        { icon: ShieldCheck, text: welcome.secure },
        { icon: Heart, text: welcome.thoughtful },
        { icon: UsersRound, text: welcome.family },
    ];

    return (
        <div className="landing-shell relative flex min-h-svh flex-col items-center justify-center overflow-hidden px-4 py-16 sm:px-6">
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -start-24 top-1/4 size-72 rounded-full border-[32px] border-primary/[0.05]"
            />
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -end-24 bottom-1/4 size-96 rounded-full border-[38px] border-chart-2/[0.06]"
            />
            <div className="relative grid w-full max-w-6xl items-center gap-8 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16">
                <aside className="blossom-panel relative hidden min-h-[620px] flex-col justify-between overflow-hidden rounded-2xl border border-border/70 p-8 shadow-[var(--shadow-card)] lg:flex xl:p-12">
                    <div className="absolute -end-16 -top-20 size-72 rounded-full border-[38px] border-white/40" />
                    <div className="relative flex items-center gap-3 font-semibold tracking-tight">
                        <span className="flex size-11 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-lg shadow-primary/20">
                            <AppLogoIcon className="size-6 fill-current" />
                        </span>
                        {navigation.brand}
                    </div>
                    <div className="relative max-w-lg space-y-5">
                        <p className="text-sm font-semibold tracking-[0.18em] text-primary uppercase">
                            {welcome.eyebrow}
                        </p>
                        <h2 className="text-4xl leading-tight font-semibold tracking-tight xl:text-5xl">
                            {welcome.title}
                        </h2>
                        <p className="max-w-md text-base leading-7 text-muted-foreground">
                            {welcome.description}
                        </p>
                    </div>
                    <div className="relative grid gap-3">
                        {highlights.map(({ icon: Icon, text }) => (
                            <div
                                key={text}
                                className="flex items-center gap-3 rounded-2xl border border-border/70 bg-card/80 px-4 py-3 shadow-sm backdrop-blur"
                            >
                                <span className="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <Icon
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="text-sm font-medium">
                                    {text}
                                </span>
                            </div>
                        ))}
                    </div>
                </aside>

                <div className="relative mx-auto w-full max-w-md">
                    <div className="mb-7 flex flex-col items-center gap-5 lg:hidden">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-3 font-medium"
                        >
                            <div className="flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-lg shadow-primary/20">
                                <AppLogoIcon className="size-8 fill-current" />
                            </div>
                            <span className="text-sm font-semibold">
                                {navigation.brand}
                            </span>
                        </Link>
                    </div>

                    <div className="mb-6 space-y-2 text-center lg:text-start">
                        <p className="text-sm font-semibold text-primary">
                            {welcome.eyebrow}
                        </p>
                        <div className="space-y-2">
                            <h1 className="text-2xl leading-snug font-semibold tracking-tight">
                                {title}
                            </h1>
                            <p className="mx-auto max-w-sm text-sm leading-6 text-muted-foreground lg:mx-0">
                                {description}
                            </p>
                        </div>
                    </div>
                    <div className="rounded-2xl border border-border/70 bg-card p-5 shadow-[var(--shadow-card)] sm:p-8">
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
