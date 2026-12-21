import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Label } from '@/components/ui/label';
import { isLocale, useLanguage } from '@/lib/language';

export function LocaleSwitcher() {
    const { locale, direction, messages } = useLanguage();
    const [processing, setProcessing] = useState(false);

    return (
        <div className="grid w-32 gap-1 sm:w-36" dir={direction}>
            <Label className="text-xs" htmlFor="locale-switcher">
                {messages.common.language}
            </Label>
            <select
                id="locale-switcher"
                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground shadow-sm outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:bg-muted disabled:opacity-70"
                value={locale}
                disabled={processing}
                onChange={(event) => {
                    const selectedLocale = event.target.value;

                    if (
                        !isLocale(selectedLocale) ||
                        selectedLocale === locale
                    ) {
                        return;
                    }

                    router.post(
                        '/language',
                        { locale: selectedLocale },
                        {
                            preserveScroll: true,
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                        },
                    );
                }}
            >
                <option value="en">English</option>
                <option value="fa">دری</option>
                <option value="ps">پښتو</option>
            </select>
        </div>
    );
}
