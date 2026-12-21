import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';
import { useLanguage } from '@/lib/language';

export default function Appearance() {
    const { messages } = useLanguage();
    const text = messages.settings;

    return (
        <>
            <Head title={text.appearanceTitle} />

            <h1 className="sr-only">{text.appearanceTitle}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={text.appearanceTitle}
                    description={text.appearanceDescription}
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: editAppearance(),
        },
    ],
};
