import {
    createContext,
    useContext,
    useEffect,
    useState,
    type ReactNode,
} from 'react';
import {
    availableLocales,
    translations,
    type Locale,
} from '@/lib/translations';

export type { Locale } from '@/lib/translations';
export type Direction = 'ltr' | 'rtl';

export function isLocale(value: string): value is Locale {
    return availableLocales.some((locale) => locale === value);
}

function resolveLocale(locale: string): Locale {
    return isLocale(locale) ? locale : 'en';
}

type LanguageContextValue = {
    locale: Locale;
    direction: Direction;
    messages: (typeof translations)[Locale];
};

const LanguageContext = createContext<LanguageContextValue | null>(null);

export function LanguageProvider({
    children,
    initialLocale,
}: {
    children: ReactNode;
    initialLocale: string;
}) {
    const [locale, setLocale] = useState(() => resolveLocale(initialLocale));
    const direction: Direction = locale === 'en' ? 'ltr' : 'rtl';

    useEffect(() => {
        setLocale(resolveLocale(initialLocale));
    }, [initialLocale]);

    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = direction;
    }, [direction, locale]);

    return (
        <LanguageContext.Provider
            value={{ locale, direction, messages: translations[locale] }}
        >
            {children}
        </LanguageContext.Provider>
    );
}

export function useLanguage() {
    const language = useContext(LanguageContext);

    if (!language) {
        throw new Error('useLanguage must be used within a LanguageProvider.');
    }

    return language;
}
