import { Link, usePage } from '@inertiajs/react';
import {
    createContext,
    useContext,
    useEffect,
    useState,
    type ReactNode,
} from 'react';
import { home } from '@/routes';
import { create as leaksCreate, index as leaksIndex } from '@/routes/leaks';
import type { Locale } from '@/types/paani';

const LOCALE_STORAGE_KEY = 'paani_locale';

const LocaleContext = createContext<{
    locale: Locale;
    setLocale: (next: Locale) => void;
}>({
    locale: 'en',
    setLocale: () => undefined,
});

export function useLocale(): {
    locale: Locale;
    setLocale: (next: Locale) => void;
} {
    return useContext(LocaleContext);
}

interface PaaniLayoutProps {
    children: ReactNode;
    activeTab?: 'supply' | 'leaks' | 'report';
}

export default function PaaniLayout({ children, activeTab }: PaaniLayoutProps) {
    const [locale, setLocaleState] = useState<Locale>('en');
    const { url } = usePage();

    useEffect(() => {
        const stored = window.localStorage.getItem(LOCALE_STORAGE_KEY);
        if (stored === 'en' || stored === 'ur') {
            setLocaleState(stored);
        }
    }, []);

    useEffect(() => {
        document.documentElement.lang = locale === 'ur' ? 'ur' : 'en';
        document.documentElement.dir = locale === 'ur' ? 'rtl' : 'ltr';
    }, [locale]);

    const setLocale = (next: Locale): void => {
        setLocaleState(next);
        window.localStorage.setItem(LOCALE_STORAGE_KEY, next);
    };

    const navItems = [
        {
            key: 'supply' as const,
            href: home.url(),
            label: locale === 'ur' ? 'پانی کی فراہمی' : 'Supply',
            icon: (
                <svg
                    className="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z" />
                </svg>
            ),
        },
        {
            key: 'leaks' as const,
            href: leaksIndex.url(),
            label: locale === 'ur' ? 'لیکج نقشہ' : 'Leaks',
            icon: (
                <svg
                    className="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    aria-hidden="true"
                >
                    <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" />
                    <circle cx="12" cy="10" r="3" />
                </svg>
            ),
        },
        {
            key: 'report' as const,
            href: leaksCreate.url(),
            label: locale === 'ur' ? 'لیکج رپورٹ' : 'Report Leak',
            icon: (
                <svg
                    className="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    aria-hidden="true"
                >
                    <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z" />
                    <circle cx="12" cy="13" r="3" />
                </svg>
            ),
        },
    ];

    return (
        <LocaleContext.Provider value={{ locale, setLocale }}>
            <div
                dir={locale === 'ur' ? 'rtl' : 'ltr'}
                lang={locale === 'ur' ? 'ur' : 'en'}
                className="min-h-dvh bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
                data-url={url}
            >
                <header className="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4">
                        <Link
                            href={home.url()}
                            className="flex items-center gap-2.5"
                        >
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-paani-600 text-white shadow-sm">
                                <svg
                                    className="h-5 w-5"
                                    viewBox="0 0 24 24"
                                    fill="currentColor"
                                    aria-hidden="true"
                                >
                                    <path d="M12 2.2c-2.8 4.4-7 9.1-7 12.8a7 7 0 1 0 14 0c0-3.7-4.2-8.4-7-12.8z" />
                                </svg>
                            </span>
                            <div className="leading-tight">
                                <div className="text-base font-semibold tracking-tight text-slate-900 dark:text-white">
                                    {locale === 'ur' ? 'پانی کب؟' : 'Pani Kab?'}
                                </div>
                                <div className="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    {locale === 'ur'
                                        ? 'کراچی · لاگ اِن کی ضرورت نہیں'
                                        : 'Karachi · No login'}
                                </div>
                            </div>
                        </Link>

                        <nav
                            className="hidden items-center gap-1 lg:flex"
                            aria-label="Primary navigation"
                        >
                            {navItems.map((item) => {
                                const isActive = activeTab === item.key;
                                return (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        prefetch
                                        className={`flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition ${
                                            isActive
                                                ? 'bg-paani-50 text-paani-700 dark:bg-paani-900/50 dark:text-paani-100'
                                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'
                                        }`}
                                    >
                                        {item.icon}
                                        <span>{item.label}</span>
                                    </Link>
                                );
                            })}
                        </nav>

                        <div
                            dir="ltr"
                            className="flex items-center rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs font-semibold dark:border-slate-700 dark:bg-slate-800"
                            role="group"
                            aria-label="Language toggle"
                        >
                            <button
                                type="button"
                                onClick={() => setLocale('en')}
                                aria-pressed={locale === 'en'}
                                className={`min-h-10 min-w-11 rounded-md px-3 transition ${
                                    locale === 'en'
                                        ? 'bg-white text-slate-900 shadow-xs dark:bg-slate-700 dark:text-white'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400'
                                }`}
                            >
                                EN
                            </button>
                            <button
                                type="button"
                                onClick={() => setLocale('ur')}
                                aria-pressed={locale === 'ur'}
                                lang="ur"
                                className={`min-h-10 min-w-11 rounded-md px-3 transition ${
                                    locale === 'ur'
                                        ? 'bg-white text-slate-900 shadow-xs dark:bg-slate-700 dark:text-white'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400'
                                }`}
                            >
                                اردو
                            </button>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl px-4 pt-5 pb-28 lg:pb-12">
                    {children}

                    <footer
                        data-testid="data-disclaimer"
                        className="mt-8 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs leading-relaxed text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400"
                    >
                        {locale === 'ur'
                            ? 'پانی کی صورتحال اور لیکج کی معلومات شہریوں کی رپورٹس سے بنتی ہیں اور غلط بھی ہو سکتی ہیں۔ اگلی فراہمی کا وقت پچھلی رپورٹس سے لگایا گیا اندازہ ہے، واٹر بورڈ کا سرکاری شیڈول نہیں۔'
                            : 'Water statuses and leak tickets come from resident reports and may be wrong. Next-supply times are estimates from past reports, not an official water utility schedule.'}
                    </footer>
                </main>

                <nav
                    className="fixed right-0 bottom-0 left-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur lg:hidden dark:border-slate-800 dark:bg-slate-900/95"
                    aria-label="Mobile navigation"
                >
                    <div className="mx-auto grid max-w-lg grid-cols-3">
                        {navItems.map((item) => {
                            const isActive = activeTab === item.key;
                            return (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    prefetch
                                    className={`flex flex-col items-center justify-center gap-1 py-2.5 text-xs font-medium transition ${
                                        isActive
                                            ? 'text-paani-600 dark:text-paani-200'
                                            : 'text-slate-500 hover:text-slate-900 dark:text-slate-400'
                                    }`}
                                >
                                    {item.icon}
                                    <span>{item.label}</span>
                                </Link>
                            );
                        })}
                    </div>
                </nav>
            </div>
        </LocaleContext.Provider>
    );
}
