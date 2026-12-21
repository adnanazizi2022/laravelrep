import { usePage } from '@inertiajs/react';
import { LocaleSwitcher } from '@/components/locale-switcher';
import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';
import { LanguageProvider, useLanguage } from '@/lib/language';

function LocalizedAuthLayout({
    title,
    description,
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const { messages } = useLanguage();
    const auth = messages.auth;
    const localizedCopy: Record<
        string,
        { title: string; description: string }
    > = {
        'Log in to your account': {
            title: auth.loginTitle,
            description: auth.loginDescription,
        },
        'Create an account': {
            title: auth.registerTitle,
            description: auth.registerDescription,
        },
        'Forgot password': {
            title: auth.forgotPasswordTitle,
            description: auth.forgotPasswordDescription,
        },
        'Reset password': {
            title: auth.resetPasswordTitle,
            description: auth.resetPasswordDescription,
        },
        'Confirm password': {
            title: auth.confirmPassword,
            description: auth.secureAreaDescription,
        },
        'Email verification': {
            title: auth.emailVerificationTitle,
            description: auth.emailVerificationDescription,
        },
        'Two-factor authentication': {
            title: auth.twoFactorTitle,
            description: auth.authenticationCodeDescription,
        },
    };
    const localized = title ? localizedCopy[title] : undefined;
    const localizedTitle = localized?.title ?? title;
    const localizedDescription = localized?.description ?? description;

    return (
        <div className="relative min-h-svh bg-background text-foreground">
            <div className="absolute end-4 top-4 z-10">
                <LocaleSwitcher />
            </div>
            <AuthLayoutTemplate
                title={localizedTitle}
                description={localizedDescription}
            >
                {children}
            </AuthLayoutTemplate>
        </div>
    );
}

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const locale = usePage().props.locale;

    return (
        <LanguageProvider initialLocale={locale}>
            <LocalizedAuthLayout title={title} description={description}>
                {children}
            </LocalizedAuthLayout>
        </LanguageProvider>
    );
}
